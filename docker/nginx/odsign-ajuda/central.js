/*
 * Central de ajuda (ajuda.odsign.com.br): aviso de cookies do Google Analytics, ligado no portal do Chatwoot. O nginx troca a
 * tag do Google por um marcador (data-odsign-analytics) e só este arquivo a carrega, depois do aceite. Sem aceite, nada vai
 * ao Google. A escolha fica no cookie odsign_ajuda_analytics (180 dias) e muda em "Preferências de cookies".
 */
(function () {
  'use strict';
  var NAME = 'odsign_ajuda_analytics';
  var PRIVACY = 'https://odsign.com.br/privacidade';

  function choice() {
    var m = document.cookie.match(new RegExp('(?:^|; )' + NAME + '=(sim|nao)'));
    return m ? m[1] : null;
  }
  function tag() {
    return document.querySelector('script[data-odsign-analytics]');
  }
  function measurementId() {
    var t = tag();
    var m = t && t.getAttribute('data-odsign-analytics').match(/[?&]id=(G-[A-Z0-9]+)/);
    return m ? m[1] : null;
  }
  function load() {
    var t = tag();
    var id = measurementId();
    if (!id || window.odsignAnalytics) return;
    window.odsignAnalytics = true;
    window['ga-disable-' + id] = false;
    var s = document.createElement('script');
    s.async = true;
    s.src = t.getAttribute('data-odsign-analytics');
    document.head.appendChild(s);
  }
  function unload() {
    var id = measurementId();
    if (id) window['ga-disable-' + id] = true;
    document.cookie.split('; ').forEach(function (c) {
      var n = c.split('=')[0];
      if (!/^_ga(_|$)/.test(n)) return;
      ['', '; domain=ajuda.odsign.com.br', '; domain=.odsign.com.br'].forEach(function (d) {
        document.cookie = n + '=; path=/; max-age=0' + d;
      });
    });
    if (!window.odsignAnalytics) return;
    // Aceite retirado com a tag já carregada: o que ela tinha na fila não sai, e a página recarrega sem ela.
    var google = /^https:\/\/([a-z0-9-]+\.)*(google-analytics|analytics\.google|googletagmanager)\.com\//;
    var send = window.fetch;
    window.fetch = function (input) {
      var url = String((input && input.url) || input);
      return google.test(url) ? Promise.resolve(new Response(null, { status: 204 })) : send.apply(this, arguments);
    };
    navigator.sendBeacon = function () { return true; };
    location.reload();
  }
  function save(value) {
    document.cookie = NAME + '=' + value + '; path=/; max-age=' + 180 * 86400 + '; SameSite=Lax; Secure';
    close();
    if (value === 'sim') load();
    else unload();
  }
  function close() {
    var el = document.getElementById('odsign-cookies');
    if (el) el.remove();
  }
  function button(label, primary, value) {
    var b = document.createElement('button');
    b.type = 'button';
    b.textContent = label;
    b.className = primary ? 'odsign-cookies-b odsign-cookies-p' : 'odsign-cookies-b';
    b.addEventListener('click', function () { save(value); });
    return b;
  }
  function ask() {
    if (!tag() || document.getElementById('odsign-cookies')) return;
    var box = document.createElement('section');
    box.id = 'odsign-cookies';
    box.setAttribute('aria-label', 'Aviso de cookies');
    var p = document.createElement('p');
    p.textContent = 'Podemos usar cookies do Google Analytics para saber quais artigos ajudam mais? Sem eles, a central e o chat funcionam igual. ';
    var a = document.createElement('a');
    a.href = PRIVACY;
    a.textContent = 'Política de privacidade';
    p.appendChild(a);
    var row = document.createElement('div');
    row.appendChild(button('Recusar', false, 'nao'));
    row.appendChild(button('Aceitar', true, 'sim'));
    box.appendChild(p);
    box.appendChild(row);
    document.body.appendChild(box);
  }
  function style() {
    if (document.getElementById('odsign-cookies-css')) return;
    var s = document.createElement('style');
    s.id = 'odsign-cookies-css';
    s.textContent = '#odsign-cookies{position:fixed;left:16px;bottom:16px;z-index:2147482000;width:min(380px,calc(100vw - 32px));box-sizing:border-box;padding:16px;border-radius:12px;background:#fff;color:#1b1b21;border:1px solid #c6c6d0;box-shadow:0 2px 8px rgba(0,0,0,.18);font-size:14px;line-height:20px}' +
      '#odsign-cookies p{margin:0 0 12px}#odsign-cookies a{color:#2f4be3;text-decoration:underline}#odsign-cookies div{display:flex;gap:8px;justify-content:flex-end}' +
      '.odsign-cookies-b{min-height:40px;padding:0 20px;border-radius:20px;border:1px solid #2f4be3;background:transparent;color:#2f4be3;font-weight:500;cursor:pointer}.odsign-cookies-p{background:#2f4be3;color:#fff}' +
      '.dark #odsign-cookies{background:#1f1f25;color:#e4e1e9;border-color:#46464f}.dark #odsign-cookies a,.dark .odsign-cookies-b:not(.odsign-cookies-p){color:#bbc3ff;border-color:#bbc3ff}' +
      '#odsign-cookies-link{background:none;border:0;padding:8px;font-size:13px;text-decoration:underline;cursor:pointer;color:inherit;opacity:.8}' +
      '@media (max-width:668px){#odsign-cookies{bottom:88px}}';
    document.head.appendChild(s);
  }
  function link() {
    var footer = document.querySelector('footer');
    if (!footer || !tag() || document.getElementById('odsign-cookies-link')) return;
    var b = document.createElement('button');
    b.type = 'button';
    b.id = 'odsign-cookies-link';
    b.textContent = 'Preferências de cookies';
    b.addEventListener('click', ask);
    footer.appendChild(b);
  }
  function start() {
    if (!tag()) return;
    style();
    link();
    var c = choice();
    if (c === 'sim') load();
    else if (c === null) ask();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
  document.addEventListener('turbo:load', start);
})();
