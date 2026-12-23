/* Petites aides : confirmation, poids, dépassement, prix, position, copier le numéro, mise à jour automatique. */
(function () {
  'use strict';
  var nb = function (n) { return Math.round(n).toLocaleString('fr-FR').replace(/[   ]/g, ' '); };

  // Confirmation avant un envoi important (problème, annulation)
  document.addEventListener('submit', function (e) {
    var f = e.target, msg = f.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) { e.preventDefault(); e.stopImmediatePropagation(); }
  }, true);

  // Évite le double envoi (les formulaires du livreur gèrent leur propre envoi)
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (e.defaultPrevented || f.hasAttribute('data-offline')) return;
    setTimeout(function () { f.querySelectorAll('button[type=submit]').forEach(function (b) { b.disabled = true; }); }, 0);
  });

  // Abonnement : prix au mois ou à l'an, montant sur le bouton
  var signup = document.querySelector('[data-signup]');
  if (signup) {
    var btn = signup.querySelector('[data-total]');
    var lbl = btn && (btn.querySelector('span') || btn);
    var upd = function () {
      var per = signup.querySelector('input[name=periodicity]:checked');
      var annual = per && per.value === 'annuel';
      signup.classList.toggle('per-annuel', annual);
      var plan = signup.querySelector('input[name=plan_id]:checked');
      if (plan && lbl) lbl.textContent = 'Je m’abonne · ' + nb(Number(plan.getAttribute(annual ? 'data-a' : 'data-m'))) + ' FCFA';
    };
    signup.addEventListener('change', upd); upd();
  }

  // Écran qui se met à jour tout seul : paiement reçu, linge qui avance, nouvelle mission, nouveau « J'ai payé »…
  var live = document.body.getAttribute('data-live');
  if (live && window.fetch) {
    var ver = document.body.getAttribute('data-v') || '';
    var every = Math.max(4, Number(document.body.getAttribute('data-every')) || 20) * 1000;
    var bar = document.getElementById('live');
    if (bar) bar.querySelector('button').addEventListener('click', function () { location.reload(); });
    // Ne pas recharger pendant une saisie
    var typing = function () {
      var a = document.activeElement;
      if (a && /^(INPUT|TEXTAREA|SELECT)$/.test(a.tagName) && !/^(radio|checkbox|button|submit)$/.test(a.type)) return true;
      var els = document.querySelectorAll('input:not([type=hidden]):not([type=radio]):not([type=checkbox]), textarea');
      for (var i = 0; i < els.length; i++) if (els[i].value !== els[i].defaultValue) return true;
      var sels = document.querySelectorAll('select');
      for (var j = 0; j < sels.length; j++) for (var k = 0; k < sels[j].options.length; k++) if (sels[j].options[k].selected !== sels[j].options[k].defaultSelected) return true;
      return false;
    };
    // Garde-fou : pas plus de 3 rechargements automatiques par minute
    var tooMany = function () {
      try {
        var key = 'fott_maj', now = Date.now();
        var l = JSON.parse(sessionStorage.getItem(key) || '[]').filter(function (t) { return now - t < 60000; });
        if (l.length >= 3) return true;
        l.push(now); sessionStorage.setItem(key, JSON.stringify(l)); return false;
      } catch (e) { return false; }
    };
    var busy = false;
    var check = function () {
      if (document.hidden || busy) return;
      busy = true;
      fetch(live, { credentials: 'same-origin', headers: { Accept: 'application/json' }, cache: 'no-store' })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (j) {
          busy = false;
          if (!j || !j.v || j.v === ver) return;
          if (!typing() && !tooMany()) { location.reload(); return; }
          if (bar) bar.hidden = false;
        })
        .catch(function () { busy = false; });
    };
    setInterval(check, every);
    document.addEventListener('visibilitychange', check);
    window.addEventListener('pageshow', function (e) { if (e.persisted) check(); });
  }

  // Poids : boutons − et +
  document.querySelectorAll('[data-step]').forEach(function (b) {
    b.addEventListener('click', function () {
      var input = b.parentNode.querySelector('input');
      var v = parseFloat(String(input.value || '0').replace(',', '.')) || 0;
      v = Math.max(0, Math.round((v + parseFloat(b.getAttribute('data-step'))) * 10) / 10);
      input.value = String(v).replace('.', ',');
      input.dispatchEvent(new Event('input', { bubbles: true }));
    });
  });

  // Dépassement : le livreur voit tout de suite le prix et demande l'accord du client
  var over = document.querySelector('[data-over]');
  var w = document.getElementById('f-weight');
  if (over && w) {
    var left = parseFloat(over.getAttribute('data-left')), price = parseFloat(over.getAttribute('data-price'));
    var calc = over.querySelector('.over-calc');
    var check = function () {
      var kg = Math.round(((parseFloat(String(w.value || '').replace(',', '.')) || 0) - left) * 100) / 100;
      over.hidden = !(kg > 0);
      over.querySelectorAll('input').forEach(function (i) { i.required = kg > 0; if (!(kg > 0)) i.checked = false; });
      if (kg > 0) calc.textContent = String(kg).replace('.', ',') + ' kg = ' + nb(kg * price) + ' FCFA';
    };
    w.addEventListener('input', check); check();
  }

  // Blanchisserie : le bouton compte les linges cochés (et le poids total)
  document.querySelectorAll('[data-batch]').forEach(function (f) {
    var b = f.querySelector('[data-batch-btn]'), lab = b && b.querySelector('span'), tot = f.querySelector('[data-batch-total]');
    if (!lab) return;
    var base = b.getAttribute('data-verb') || '';
    var nl = function (n) { return n + ' linge' + (n > 1 ? 's' : ''); };
    var upd = function () {
      var on = f.querySelectorAll('input[name=ids]:checked'), kg = 0;
      for (var i = 0; i < on.length; i++) kg += parseFloat(on[i].getAttribute('data-kg')) || 0;
      lab.textContent = base + ' ' + nl(on.length);
      if (tot) tot.textContent = nl(on.length) + ' · ' + String(Math.round(kg * 100) / 100).replace('.', ',') + '\u00a0kg';
      b.disabled = !on.length;
    };
    f.addEventListener('change', upd); upd();
  });

  // Position GPS facultative
  document.querySelectorAll('[data-geo]').forEach(function (b) {
    var box = b.closest('[data-geo-box]'), label = b.querySelector('span');
    if (!('geolocation' in navigator)) { b.hidden = true; return; }
    b.addEventListener('click', function () {
      label.textContent = 'Recherche de la position…';
      navigator.geolocation.getCurrentPosition(function (p) {
        box.querySelector('input[name=lat]').value = p.coords.latitude.toFixed(6);
        box.querySelector('input[name=lng]').value = p.coords.longitude.toFixed(6);
        b.classList.add('is-ok'); label.textContent = 'Position ajoutée';
      }, function () { label.textContent = 'Position indisponible. Ce n’est pas grave.'; }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 });
    });
  });

  // Mot de passe : bouton œil pour l'afficher ou le masquer
  var svg = function (d) { return '<svg class="ic" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + d + '</svg>'; };
  var eye = '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>';
  document.querySelectorAll('input[type=password]').forEach(function (input) {
    var box = document.createElement('span'), b = document.createElement('button');
    box.className = 'pwd'; b.type = 'button'; b.className = 'pwd-eye';
    input.parentNode.insertBefore(box, input); box.appendChild(input); box.appendChild(b);
    var show = function (on) {
      input.type = on ? 'text' : 'password';
      b.innerHTML = svg(on ? eye + '<path d="M4 4l16 16"/>' : eye);
      b.setAttribute('aria-label', on ? 'Masquer le mot de passe' : 'Afficher le mot de passe');
    };
    b.addEventListener('click', function () { show(input.type === 'password'); });
    // Remasqué à l'envoi, pour que le navigateur le traite bien comme un mot de passe
    if (input.form) input.form.addEventListener('submit', function () { show(false); });
    show(false);
  });

  // Copier le numéro de paiement
  document.querySelectorAll('[data-copy]').forEach(function (b) {
    b.addEventListener('click', function () {
      var t = b.getAttribute('data-copy'), label = b.querySelector('span');
      var done = function () { if (label) label.textContent = 'Copié'; };
      if (navigator.clipboard) navigator.clipboard.writeText(t).then(done, function () {}); else done();
    });
  });
})();
