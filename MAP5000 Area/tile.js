/* MAP5000 Bereich – Kachel: logischer Zustand groß, Scharf/Unscharf, Vorfälle mit Quittieren und Stummschalten,
   ab compact die Gründe fehlender Schaltbereitschaft, ab wide die Testmodi (Gehtest, Bewegungsmeldertest, Gong).
   Daten: TileVariable-Beschreibungen der Statusvariablen (d.state, d.armed, …) sowie d.incidents und d.reasons. */
(function () {
  'use strict';
  const { T, esc } = MT;

  // Rolle (Zustandsfarbe) je logischem Zustand (AreaState), nur wenn die Darstellung der Variable keine Farbe liefert
  const STATE_ROLE = { 0: 'ok', 1: 'warning', 2: 'info', 4: 'event', 5: 'event', 6: 'error' };
  // Rolle eines Vorfalls: Alarm und Sabotage = Fehler, Störung = Ereignis
  const incidentRole = i => i.alarm || i.tamper ? 'error' : 'event';

  // Zustand als große Anzeige in der Farbe der Darstellung, ohne diese in der Zustandsfarbe
  function stateBlock(d) {
    const s = d.state;
    if (!s) return '<div class="empty">' + esc(T('No data')) + '</div>';
    const color = MT.color(s.color);
    return '<div class="kpi state ' + (color ? '' : STATE_ROLE[s.value] || '') + '"' + (color ? ' style="color:' + color + '"' : '') + '>' +
      '<div class="big">' + (s.icon ? MT.icon(s.icon) : '') + '</div>' +
      '<div class="sub">' + esc(MT.vtext(s)) + '</div></div>';
  }

  // Scharf / Zwangsscharf / Unscharf; deaktiviert, was die Zentrale gerade nicht ausführen würde.
  // Zwangsscharf erscheint nur, wenn die letzte Scharfschalt-Info (Aktualisieren) readyToForceArm meldet.
  function armButtons(d) {
    const armed = !!(d.armed && d.armed.value);
    const canOperate = !!(d.armed && d.armed.action) && !(d.oiiArmable && d.oiiArmable.value === false);
    const readyArm = !d.readyToArm || d.readyToArm.value;
    const readyForceArm = d.readyToForceArm === true;
    const readyDisarm = !d.readyToDisarm || d.readyToDisarm.value;
    let html = '<div class="head" style="padding-right:0;gap:6px">';
    if (!armed) {
      html += '<button class="tool primary" data-act="armed" data-value="true"' + (canOperate && readyArm ? '' : ' disabled') + '>' + MT.icon('lock') + ' ' + esc(T('Arm')) + '</button>';
      // Zwangsscharf nur zeigen, wenn die letzte Scharfschalt-Info es anbietet (sonst steht es gar nicht zur Verfügung)
      if (canOperate && readyForceArm) {
        html += '<button class="tool danger" data-act="ForceArm" data-value="true" data-confirm="' + esc(T('Force arm? All faulted devices will be bypassed.')) + '">' + MT.icon('lock-open') + ' ' + esc(T('Force arm')) + '</button>';
      }
    } else {
      html += '<button class="tool primary" data-act="armed" data-value="false"' + (canOperate && readyDisarm ? '' : ' disabled') + '>' + MT.icon('lock-open') + ' ' + esc(T('Disarm')) + '</button>';
    }
    return html + '</div>';
  }

  function incidentList(d, size) {
    const list = Array.isArray(d.incidents) ? d.incidents : [];
    let head = '<div class="ghead"><span>' + esc(T('Incidents')) + (list.length ? ' (' + list.length + ')' : '') + '</span>';
    if (list.length) {
      head += '<button class="tool" data-act="HandleIncidents" data-value="true">' + esc(T('Handle all')) + '</button>' +
        '<button class="tool" data-act="SilenceIncidents" data-value="true">' + esc(T('Silence all')) + '</button>';
    }
    head += '</div>';
    if (!list.length) return '<div class="group grow">' + head + '<div class="empty">' + esc(T('No incidents')) + '</div></div>';
    const rows = list.map(i => '<li class="row' + (incidentRole(i) === 'error' ? ' new error' : '') + '"><span class="ico ' + incidentRole(i) + '">' + MT.icon(i.alarm ? 'bell' : 'triangle-exclamation') + '</span>' +
      '<span class="main"><span class="l1">' + esc(i.text) + '</span><span class="l2">' + esc(i.device) + (i.handled ? ' · ' + esc(T('handled')) : '') + '</span></span>' +
      '<span class="side">' + esc(i.time) + (i.url ? '<button class="tool icon" data-act="HandleIncident" data-value="' + MT.val(i.url) + '" title="' + esc(T('Handle')) + '">' + MT.icon('check') + '</button>' +
        '<button class="tool icon" data-act="SilenceIncident" data-value="' + MT.val(i.url) + '" title="' + esc(T('Silence')) + '">' + MT.icon('volume-xmark') + '</button>' : '') + '</span></li>').join('');
    return '<div class="group grow">' + head + '<ul class="list">' + rows + '</ul></div>';
  }

  function reasons(d) {
    const text = d.reasons && d.reasons.value ? String(d.reasons.value) : '';
    let head = '<div class="ghead"><span>' + esc(T('Reasons')) + '</span><button class="tool" data-act="UpdateArmingInfo" data-value="true">' + esc(T('Update')) + '</button></div>';
    const body = text ? '<ul class="list">' + text.split('; ').map(r => '<li class="row"><span class="main"><span class="l1" style="white-space:normal">' + esc(r) + '</span></span></li>').join('') + '</ul>'
      : '<div class="empty">' + esc(T('No obstacles known')) + '</div>';
    return '<div class="group">' + head + body + '</div>';
  }

  // Testmodus (Aufzählung mit Aktion) als Segmentschalter: Optionen aus der Darstellung der Variable
  function testMode(v) {
    if (!v || !Array.isArray(v.options) || !v.options.length) return '';
    return '<div class="seg">' + v.options.map(o => '<button' + (o.value === v.value ? ' class="on"' : '') + (v.action ? '' : ' disabled') +
      ' data-act="' + esc(v.ident) + '" data-value="' + MT.val(o.value) + '">' + (o.icon ? MT.icon(o.icon) + ' ' : '') + esc(T(o.caption)) + '</button>').join('') + '</div>';
  }

  function tests(d) {
    const items = [testMode(d.testMode), MT.toggle(d.chime)].filter(x => x);
    if (!items.length) return '';
    return '<div class="group"><div class="ghead"><span>' + esc(T('Test modes')) + '</span></div><div class="switches">' + items.join('') + '</div></div>';
  }

  // Alarm/Störung: aktiv in der Zustandsfarbe, sonst getönt neutral; eine Farbe der Darstellung geht vor (MT.badge)
  function badges(d) {
    return '<div class="head" style="padding-right:0">' + MT.badge(d.alarm, d.alarm && d.alarm.value ? 'error' : 'neutral tint') + MT.badge(d.trouble, d.trouble && d.trouble.value ? 'event' : 'neutral tint') +
      (d.bypassed && d.bypassed.value > 0 ? MT.badge(d.bypassed) : '') + '</div>';
  }

  MT.render = (d, size) => {
    if (!d.state) return '<div class="empty">' + esc(T('No data')) + '</div>';
    if (size === 'mini') return stateBlock(d);
    if (size === 'compact') return stateBlock(d) + badges(d) + armButtons(d);
    if (size === 'wide') {
      return '<div class="cols"><div class="col side">' + stateBlock(d) + badges(d) + armButtons(d) + '</div>' +
        '<div class="col main">' + incidentList(d, size) + reasons(d) + '</div></div>';
    }
    return '<div class="cols"><div class="col side">' + stateBlock(d) + badges(d) + armButtons(d) + tests(d) + '</div>' +
      '<div class="col main">' + incidentList(d, size) + reasons(d) + '</div></div>';
  };
})();
