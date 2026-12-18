<?php
declare(strict_types=1);

/*
 * Rule Scheduler state, with a manual "Purge on now / off now" override that never edits the weekly schedule.
 * Used by api/schedule.php (dashboard) and its cron run, so it stays PHP 7.3 compatible.
 *
 * The override is saved beside the schedule as ['mode' => 'on'|'off', 'at' => ISO time]. It lasts until the next
 * scheduled change after 'at', or until it is switched back.
 */

class ScheduleConflict extends RuntimeException {}

function schedule_profile(array $cfg, string $id): array {
  foreach ($cfg['profiles'] as $p) if (($p['id'] ?? '') === $id) return $p;
  return $cfg['profiles'][0];
}
function schedule_is_purge(array $profile): bool { return ($profile['pvp_mode'] ?? '') === 'WHOLE_MAP_KOS'; }

function schedule_occurrence(DateTimeImmutable $monday, string $day, string $time): DateTimeImmutable {
  $days = ['MONDAY','TUESDAY','WEDNESDAY','THURSDAY','FRIDAY','SATURDAY','SUNDAY'];
  list($h, $m) = array_map('intval', explode(':', $time));
  return $monday->modify('+'.array_search($day, $days, true).' days')->setTime($h, $m, 0);
}

// The scheduled event running at $at, and every start or end after it, soonest first.
function schedule_scan(array $cfg, DateTimeImmutable $at): array {
  $active = null; $changes = [];
  if (empty($cfg['enabled'])) return [$active, $changes];
  $at = $at->setTimezone(new DateTimeZone($cfg['timezone']));
  $monday = $at->modify('monday this week')->setTime(0, 0, 0);
  foreach ($cfg['schedules'] as $row) {
    if (empty($row['enabled'])) continue;
    foreach (['-1 week', '+0 week', '+1 week'] as $offset) {
      $base = $monday->modify($offset);
      $start = schedule_occurrence($base, $row['start_day'], $row['start_time']);
      $end = schedule_occurrence($base, $row['end_day'], $row['end_time']);
      if ($end <= $start) $end = $end->modify('+1 week');
      if ($at >= $start && $at < $end) $active = ['row' => $row, 'start' => $start, 'end' => $end];
      if ($start > $at) $changes[] = ['at' => $start, 'type' => 'start', 'name' => $row['name'], 'profile' => $row['profile'], 'until' => $end];
      if ($end > $at) $changes[] = ['at' => $end, 'type' => 'end', 'name' => $row['name'], 'profile' => $cfg['default_profile'], 'until' => null];
    }
  }
  usort($changes, function ($a, $b) { return $a['at'] <=> $b['at']; });
  return [$active, $changes];
}

// The saved override while it still applies, otherwise null.
function schedule_live_override(array $cfg, DateTimeImmutable $now): ?array {
  $o = $cfg['override'] ?? null;
  if (!is_array($o) || !in_array($o['mode'] ?? '', ['on', 'off'], true) || empty($o['at'])) return null;
  $changes = schedule_scan($cfg, new DateTimeImmutable($o['at']))[1];
  return $changes && $changes[0]['at'] <= $now ? null : ['mode' => $o['mode'], 'at' => $o['at']];
}

function schedule_state(array $cfg, ?DateTimeImmutable $now = null): array {
  $tz = new DateTimeZone($cfg['timezone']);
  $now = $now ? $now->setTimezone($tz) : new DateTimeImmutable('now', $tz);
  list($active, $changes) = schedule_scan($cfg, $now);
  $profile = schedule_profile($cfg, $active ? $active['row']['profile'] : $cfg['default_profile']);
  $event = $active ? $active['row']['name'] : null;
  $since = $active ? $active['start'] : null; $until = $active ? $active['end'] : null;
  $next = $changes[0] ?? null; $enabled = !empty($cfg['enabled']);
  $override = schedule_live_override($cfg, $now); $overrideUntil = $next ? $next['at'] : null;

  if ($override && $override['mode'] === 'on' && !schedule_is_purge($profile)) {
    $profile = schedule_profile($cfg, 'weekend_purge'); $event = 'Purge (manual)'; $enabled = true;
    $since = (new DateTimeImmutable($override['at']))->setTimezone($tz); $until = $overrideUntil;
    // Runs straight into a scheduled Purge: report one Purge, or the mod would end it and start it again.
    if ($next && $next['type'] === 'start' && schedule_is_purge(schedule_profile($cfg, $next['profile']))) {
      $until = $next['until'];
      $next = ['at' => $until, 'type' => 'end', 'name' => $next['name'], 'profile' => $cfg['default_profile']];
    }
  } elseif ($override && $override['mode'] === 'off' && schedule_is_purge($profile)) {
    $default = schedule_profile($cfg, $cfg['default_profile']);
    $profile = schedule_is_purge($default) ? schedule_profile($cfg, 'weekday') : $default;
    // The end of the event that was switched off is no longer a change anyone will see.
    foreach ($changes as $change) {
      $next = $change;
      if (!$active || $change['type'] !== 'end' || $change['at'] != $active['end']) break;
    }
    $event = $since = $until = null;
  } else {
    $override = null;
  }

  $iso = function ($t) { return $t ? $t->format(DateTimeInterface::ATOM) : null; };
  return [
    'now' => $iso($now), 'timezone' => $cfg['timezone'], 'enabled' => $enabled, 'active_event' => $event, 'active_profile' => $profile,
    'active_since' => $iso($since), 'active_until' => $iso($until),
    'next_transition' => $next ? ['at' => $iso($next['at']), 'type' => $next['type'], 'name' => $next['name'], 'profile' => $next['profile']] : null,
    'override' => $override ? ['mode' => $override['mode'], 'since' => $override['at'], 'until' => $iso($overrideUntil)] : null,
  ];
}

// Purge on or off now. Asking for what the schedule already does just removes the override.
function schedule_set_purge(array $cfg, bool $on, DateTimeImmutable $now): array {
  unset($cfg['override']);
  $state = schedule_state($cfg, $now);
  if (($state['enabled'] && schedule_is_purge($state['active_profile'])) !== $on) {
    $cfg['override'] = ['mode' => $on ? 'on' : 'off', 'at' => $now->setTimezone(new DateTimeZone('UTC'))->format(DateTimeInterface::ATOM)];
  }
  return $cfg;
}

// A page loaded before someone else's save must not put the old times back. $saved is null before the first save.
function schedule_merge_save(?array $saved, array $cleaned, array $input, DateTimeImmutable $now): array {
  unset($cleaned['override']);
  if ($saved === null) return $cleaned;
  if (($input['updated_at'] ?? null) !== ($saved['updated_at'] ?? null)) {
    throw new ScheduleConflict('Not saved: the schedule was changed after this page was opened. Press Reset to load the latest times, then make your change again.');
  }
  $override = schedule_live_override($saved, $now);
  if ($override) $cleaned['override'] = $override;
  return $cleaned;
}
