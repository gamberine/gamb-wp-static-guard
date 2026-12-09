(function () {
  'use strict';
  var script = document.getElementById('gamb-static-search');
  if (!script) return;
  var index;
  function load() {
    if (!index) {
      index = fetch(script.getAttribute('data-index')).then(function (response) {
        if (!response.ok) throw new Error('Busca indisponível');
        return response.json();
      });
    }
    return index;
  }
  function normalize(value) {
    return String(value || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
  }
  function initialize() {
    document.querySelectorAll('input[name="s"], input[type="search"], input.search-field').forEach(function (input, number) {
      if (input.disabled || input.hidden || input.type === 'hidden') return;
      var landmark = input.closest('[role="search"], search') || input.form || input.parentElement;
      if (!landmark.hasAttribute('role') && landmark.tagName !== 'SEARCH') landmark.setAttribute('role', 'search');
      if (!input.hasAttribute('aria-label') && !input.hasAttribute('aria-labelledby') && !input.labels.length) {
        input.setAttribute('aria-label', 'Pesquisar no site');
      }
      var status = document.createElement('span');
      status.setAttribute('role', 'status');
      status.setAttribute('aria-live', 'polite');
      status.style.cssText = 'position:absolute;width:1px;height:1px;padding:0;overflow:hidden;clip-path:inset(50%);white-space:nowrap';
      var box = document.createElement('div');
      box.id = 'gamb-search-results-' + number;
      box.style.cssText = 'display:none;position:absolute;z-index:99999;background:#fff;color:#1e293b;border:1px solid #cbd5e1;border-radius:8px;box-shadow:0 10px 25px rgba(0,0,0,.12);max-height:340px;overflow:auto;width:100%;margin-top:4px;padding:8px';
      input.setAttribute('aria-controls', box.id);
      input.parentNode.style.position = 'relative';
      input.parentNode.append(status, box);
      var revision = 0;
      function close() {
        revision++;
        box.style.display = 'none';
        status.textContent = '';
      }
      function navigate(event) {
        if (box.style.display === 'none') return;
        var links = Array.from(box.querySelectorAll('a'));
        var active = links.indexOf(document.activeElement);
        if (event.key === 'Escape') {
          event.preventDefault();
          close();
          input.focus();
        } else if (links.length && (event.key === 'ArrowDown' || event.key === 'ArrowUp')) {
          event.preventDefault();
          var next = event.key === 'ArrowDown' ? active + 1 : (active < 0 ? links.length - 1 : active - 1);
          (links[next] || input).focus();
        } else if (event.key === 'Enter' && event.target === input && links.length) {
          event.preventDefault();
          links[0].click();
        }
      }
      input.addEventListener('keydown', navigate);
      box.addEventListener('keydown', navigate);
      function search() {
        var request = ++revision;
        var query = normalize(input.value.trim());
        box.replaceChildren();
        if (query.length < 2) { close(); return; }
        load().then(function (items) {
          if (request !== revision || query !== normalize(input.value.trim())) return;
          box.replaceChildren();
          var hits = items.filter(function (item) {
            return normalize(item.title + ' ' + item.content).indexOf(query) !== -1;
          }).slice(0, 10);
          hits.forEach(function (hit) {
            var row = document.createElement('div');
            row.style.cssText = 'padding:8px;border-bottom:1px solid #f1f5f9';
            var link = document.createElement('a');
            var url = new URL(hit.url, location.href);
            if (url.origin !== location.origin) return;
            link.href = url.href;
            link.textContent = hit.title;
            link.style.cssText = 'font-weight:600;display:block';
            var excerpt = document.createElement('div');
            excerpt.textContent = hit.excerpt || '';
            row.append(link, excerpt);
            box.appendChild(row);
          });
          var count = box.querySelectorAll('a').length;
          if (!count) box.textContent = 'Nenhum resultado encontrado.';
          status.textContent = count ? count + (count === 1 ? ' resultado encontrado.' : ' resultados encontrados.') : box.textContent;
          box.style.display = 'block';
        }).catch(function () {
          index = null;
          if (request !== revision || query !== normalize(input.value.trim())) return;
          box.textContent = 'Busca indisponível. Tente novamente.';
          status.textContent = box.textContent;
          box.style.display = 'block';
        });
      }
      input.addEventListener('input', search);
      if (input.form) input.form.addEventListener('submit', function (event) {
        event.preventDefault();
        search();
      });
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize);
  else initialize();
})();
