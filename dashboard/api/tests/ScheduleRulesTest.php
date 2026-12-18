<?php
declare(strict_types=1);

/*
 * Manual Purge override and stale-save guard. CLI only, no files or network.
 *   php dashboard/api/tests/ScheduleRulesTest.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/schedule-rules.php';

$checks = 0;
function check_rule($want, $got, string $message): void {
  global $checks; $checks++;
  if ($want !== $got) { fwrite(STDERR, "FAIL: $message\n want ".json_encode($want)."\n got  ".json_encode($got)."\n"); exit(1); }
}
function at(string $t): DateTimeImmutable { return new DateTimeImmutable($t, new DateTimeZone('Europe/London')); }
function mode_at(array $cfg, string $t): string { $s = schedule_state($cfg, at($t)); return $s['enabled'] && schedule_is_purge($s['active_profile']) ? 'PURGE' : 'normal'; }

$cfg = ['enabled' => true, 'timezone' => 'Europe/London', 'default_profile' => 'weekday', 'updated_at' => 'v1',
  'profiles' => [['id' => 'weekday', 'pvp_mode' => 'ZONE_ONLY'], ['id' => 'safe', 'pvp_mode' => 'SAFE'], ['id' => 'weekend_purge', 'pvp_mode' => 'WHOLE_MAP_KOS']],
  'schedules' => [['id' => 'weekend-purge', 'name' => 'Weekend Purge', 'profile' => 'weekend_purge', 'start_day' => 'SATURDAY', 'start_time' => '00:01', 'end_day' => 'MONDAY', 'end_time' => '00:01', 'enabled' => true]]];

// 18 December 2026 is a Friday. No override: the schedule decides.
check_rule(['normal', 'PURGE', 'PURGE', 'normal'], [mode_at($cfg, '2026-12-19 00:00:59'), mode_at($cfg, '2026-12-19 00:01'), mode_at($cfg, '2026-12-21 00:00:59'), mode_at($cfg, '2026-12-21 00:01')], 'plain schedule');

// Friday evening, on then off again: what went wrong on 18 December.
$on = schedule_set_purge($cfg, true, at('2026-12-18 21:27'));
check_rule($cfg['schedules'], $on['schedules'], 'switching on leaves the schedule alone');
check_rule('PURGE', mode_at($on, '2026-12-18 21:30'), 'on now');
check_rule($cfg, schedule_set_purge($on, false, at('2026-12-18 21:30')), 'off again restores exactly the old settings');

// It must run into the scheduled Purge without the mod seeing an end and a new start.
$s = schedule_state($on, at('2026-12-18 21:30'));
check_rule(['2026-12-21T00:01:00+00:00', 'end', '2026-12-19T00:01:00+00:00'], [$s['active_until'], $s['next_transition']['type'], $s['override']['until']], 'manual Purge joins the scheduled one');
check_rule(['PURGE', 'PURGE', 'normal'], [mode_at($on, '2026-12-19 00:00:59'), mode_at($on, '2026-12-19 00:02'), mode_at($on, '2026-12-21 00:02')], 'then follows the schedule');
check_rule(null, schedule_state($on, at('2026-12-19 00:02'))['override'], 'override has ended');
check_rule('normal', mode_at($on, '2026-12-23 12:00'), 'old override does not come back');

// Off during the scheduled Purge lasts for the rest of it, and the next weekend still runs.
$off = schedule_set_purge($cfg, false, at('2026-12-19 12:00'));
check_rule(['normal', 'normal', 'normal', 'PURGE'], [mode_at($off, '2026-12-19 12:01'), mode_at($off, '2026-12-20 23:59'), mode_at($off, '2026-12-22 12:00'), mode_at($off, '2026-12-26 00:01')], 'off for this weekend only');
$s = schedule_state($off, at('2026-12-19 12:01'));
check_rule([null, null, 'start', '2026-12-26T00:01:00+00:00'], [$s['active_event'], $s['active_until'], $s['next_transition']['type'], $s['next_transition']['at']], 'next Purge shown is next weekend');
check_rule($cfg, schedule_set_purge($off, true, at('2026-12-19 13:00')), 'on again goes back to the schedule');
check_rule($cfg, schedule_set_purge($cfg, false, at('2026-12-18 12:00')), 'off when already off changes nothing');

// Works with no events and with scheduling switched off, until switched back.
foreach ([array_replace($cfg, ['schedules' => []]), array_replace($cfg, ['enabled' => false])] as $bare) {
  $m = schedule_set_purge($bare, true, at('2026-12-16 12:00')); $s = schedule_state($m, at('2027-01-16 12:00'));
  check_rule([true, null, null], [$s['enabled'], $s['active_until'], $s['next_transition']], 'no end time without a schedule');
  check_rule('PURGE', mode_at($m, '2027-01-16 12:00'), 'stays on until switched off');
  check_rule($bare, schedule_set_purge($m, false, at('2027-01-16 12:00')), 'switches off');
}
check_rule('weekday', schedule_state(array_replace($cfg, ['enabled' => false]), at('2026-12-19 12:00'))['active_profile']['id'], 'scheduling off means normal rules, with punishments');

// Clocks change on 28 March 2027: the Purge still ends at 00:01 local time.
check_rule('2027-03-29T00:01:00+01:00', schedule_state($cfg, at('2027-03-27 12:00'))['active_until'], 'daylight saving');

// A stale page cannot save, a current one can, and neither can touch or drop the override.
$now = at('2026-12-18 21:40');
$new = array_replace($cfg, ['updated_at' => 'v2']);
check_rule($on['override'], schedule_merge_save($on, $new, ['updated_at' => 'v1', 'override' => ['mode' => 'off', 'at' => 'x']], $now)['override'], 'save keeps the live override');
check_rule(false, isset(schedule_merge_save($on, $new, ['updated_at' => 'v1'], at('2026-12-22 12:00'))['override']), 'save drops an ended override');
check_rule($new, schedule_merge_save(null, $new, [], $now), 'first ever save');
foreach ([['updated_at' => 'v0'], []] as $stale) {
  $error = null;
  try { schedule_merge_save($cfg, $new, $stale, $now); } catch (ScheduleConflict $e) { $error = $e; }
  check_rule(true, $error !== null, 'stale save refused');
}
echo "PASS: $checks schedule checks\n";
