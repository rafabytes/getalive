/* Início do wp-admin: busca os quadros por AJAX (inc/dashboard.php), troca o período, atualiza e filtra as ações. */
(function () {
  'use strict';
  var cfg = window.gaDash;
  if (!cfg) return;

  var FEED_MAX = 12;

  function boxes() { return document.querySelectorAll('[data-ga-box]'); }

  /* Os quadros do WordPress e os do Google (que podem demorar) chegam em pedidos separados. */
  function load(period, refresh) {
    var groups = {};
    boxes().forEach(function (b) { var g = b.getAttribute('data-ga-grupo') || 'wp'; (groups[g] = groups[g] || []).push(b); });
    Object.keys(groups).forEach(function (g) { loadGroup(g, groups[g], period, refresh); });
  }

  function loadGroup(group, list, period, refresh) {
    list.forEach(function (b) { b.setAttribute('aria-busy', 'true'); b.classList.add('ga-q-ocupado'); });
    var data = new FormData();
    data.append('action', cfg.acao);
    data.append('nonce', cfg.nonce);
    data.append('grupo', group);
    if (period) data.append('periodo', period);
    if (refresh) data.append('renovar', '1');
    if (cfg.demo) data.append('demo', '1');
    fetch(cfg.ajax, { method: 'POST', body: data, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (r) {
        if (!r || !r.success) throw new Error('falhou');
        list.forEach(function (b) {
          var h = r.data.html[b.getAttribute('data-ga-box')];
          b.innerHTML = typeof h === 'string' ? h : '';
          b.setAttribute('aria-busy', 'false');
          b.classList.remove('ga-q-ocupado');
        });
      })
      .catch(function () {
        list.forEach(function (b) {
          b.innerHTML = '<p class="ga-q-vazio">' + cfg.erro + '</p>';
          b.setAttribute('aria-busy', 'false');
          b.classList.remove('ga-q-ocupado');
        });
      });
  }

  /* Ações recentes: mostra até FEED_MAX itens do tipo escolhido. */
  function filterFeed(button) {
    var box = button.closest('[data-ga-box]');
    var type = button.getAttribute('data-ga-feed');
    box.querySelectorAll('[data-ga-feed]').forEach(function (b) { b.setAttribute('aria-pressed', b === button ? 'true' : 'false'); });
    var shown = 0;
    box.querySelectorAll('.ga-feed li').forEach(function (li) {
      var match = type === 'tudo' || li.getAttribute('data-tipo') === type;
      li.hidden = !match || shown >= FEED_MAX;
      if (match && shown < FEED_MAX) shown++;
    });
    var empty = box.querySelector('.ga-feed-vazio');
    if (!shown && !empty) {
      empty = document.createElement('p');
      empty.className = 'ga-q-vazio ga-feed-vazio';
      empty.textContent = 'Nada deste tipo entre as ações mais recentes.';
      box.querySelector('.ga-feed').after(empty);
    } else if (shown && empty) {
      empty.remove();
    }
  }

  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-ga-period],[data-ga-refresh],[data-ga-feed]');
    if (!b) return;
    if (b.hasAttribute('data-ga-feed')) {
      filterFeed(b);
    } else if (b.hasAttribute('data-ga-period')) {
      if (b.getAttribute('aria-pressed') === 'true') return;
      load(b.getAttribute('data-ga-period'), false);
    } else {
      var on = document.querySelector('[data-ga-period][aria-pressed="true"]');
      load(on ? on.getAttribute('data-ga-period') : 0, true);
    }
  });

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { load(0, false); });
  else load(0, false);
})();
