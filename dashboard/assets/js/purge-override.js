// "Purge on now / off now" for the Rule Scheduler page. Load after app.js, whose scheduler functions it uses.
(() => {
  const box = document.querySelector('.scheduler-live');
  if (!box) return;
  const button = document.createElement('button');
  const note = document.createElement('small');
  button.type = 'button'; button.className = 'secondary-btn'; button.style.marginTop = '10px'; button.hidden = true;
  note.setAttribute('role', 'status');
  box.append(button, note);

  const purgeOn = () => scheduleState.enabled && scheduleState.active_profile?.pvp_mode === 'WHOLE_MAP_KOS';
  const when = iso => new Intl.DateTimeFormat(undefined, { weekday: 'short', hour: '2-digit', minute: '2-digit', timeZone: scheduleConfig.timezone }).format(new Date(iso));

  function render() {
    // An API without this feature sends no override key; keep the button hidden there.
    button.hidden = !scheduleState || !('override' in scheduleState);
    if (button.hidden) { note.textContent = ''; return; }
    button.textContent = purgeOn() ? 'Purge off now' : 'Purge on now';
    const o = scheduleState.override;
    note.textContent = o ? `Switched ${o.mode} by hand. ${o.until ? `The schedule takes over ${when(o.until)}.` : 'Stays until you switch it back.'}` : '';
  }

  const renderSchedulerBase = renderScheduler;
  renderScheduler = function () { renderSchedulerBase(); render(); };

  button.addEventListener('click', async () => {
    const on = !purgeOn();
    if (!confirm(on ? 'Start the Purge now? The whole map becomes KOS and bases can be raided.' : 'Stop the Purge now?')) return;
    button.disabled = true;
    set('scheduler-message', 'Sending to the server…');
    try {
      const data = await scheduleRequest('POST', { purge: on });
      syncScheduleInputs(); // keep edits that are not saved yet
      scheduleState = data.state;
      renderScheduler();
      set('scheduler-message', data.publish?.ok ? `Purge switched ${on ? 'on' : 'off'}. Your weekly schedule is unchanged.` : `Not delivered to the server yet: ${data.publish?.error || 'unknown error'}. It is retried every minute.`);
    } catch (e) { set('scheduler-message', e.message); }
    button.disabled = false;
  });
  render();
})();
