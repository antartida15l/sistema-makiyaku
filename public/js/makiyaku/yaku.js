/* Yaku: chat con el asistente. Funciona en la pagina /asistente y en la burbuja flotante. */
(function (w, d) {
  'use strict';
  var CFG = w.MK_CFG || {};
  var RUTA = CFG.rutas && CFG.rutas.yaku;
  if (!RUTA) return;
  var CLAVE = 'mk-yaku-historial';

  function cargar() { try { return JSON.parse(sessionStorage.getItem(CLAVE) || '[]'); } catch (e) { return []; } }
  function guardar(h) { try { sessionStorage.setItem(CLAVE, JSON.stringify(h.slice(-24))); } catch (e) {} }
  var historial = cargar();

  function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  // Markdown minimo y seguro: se escapa primero, luego negritas, codigo y listas.
  function md(t) {
    var h = esc(t).replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>').replace(/`([^`]+)`/g, '<code>$1</code>');
    var out = [], lista = null;
    h.split('\n').forEach(function (l) {
      var m = l.match(/^\s*(?:[-•*]|(\d+)[.)])\s+(.*)$/);
      if (m) {
        var tipo = m[1] ? 'ol' : 'ul';
        if (lista !== tipo) { if (lista) out.push('</' + lista + '>'); out.push('<' + tipo + '>'); lista = tipo; }
        out.push('<li>' + m[2] + '</li>');
      } else {
        if (lista) { out.push('</' + lista + '>'); lista = null; }
        if (l.trim()) out.push('<p>' + l + '</p>');
      }
    });
    if (lista) out.push('</' + lista + '>');
    return out.join('');
  }

  function iniciar(raiz) {
    var log = raiz.querySelector('[data-yaku-log]'), form = raiz.querySelector('[data-yaku-form]');
    var input = form.querySelector('textarea'), sug = raiz.querySelector('[data-yaku-sug]');
    var ocupado = false;

    function burbuja(rol, texto, animar) {
      var b = d.createElement('div');
      b.className = 'yk-msg yk-' + (rol === 'user' ? 'user' : 'bot') + (animar ? ' yk-in' : '');
      if (rol !== 'user') b.innerHTML = '<span class="yk-av" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22a7 7 0 0 0 7-7c0-2-1-3.9-3-5.5s-3.5-4-4-6.5c-.5 2.5-2 4.9-4 6.5C6 11.1 5 13 5 15a7 7 0 0 0 7 7z"/></svg></span>';
      var c = d.createElement('div'); c.className = 'yk-txt';
      if (rol === 'user') c.textContent = texto; else c.innerHTML = md(texto);
      b.appendChild(c);
      if (rol !== 'user' && animar !== 'saludo' && w.speechSynthesis) {
        var hablar = d.createElement('button'); hablar.type = 'button'; hablar.className = 'yk-hablar'; hablar.setAttribute('aria-label', 'Escuchar respuesta'); hablar.title = 'Escuchar';
        hablar.innerHTML = ICO_PARLANTE; hablar.addEventListener('click', function () { leer(texto, hablar); });
        c.appendChild(hablar);
      }
      log.appendChild(b); log.scrollTop = log.scrollHeight;
      return c;
    }
    function pintar() {
      log.innerHTML = '';
      burbuja('model', '¡Hola! Soy **Yaku**, tu asistente de Makiyaku. Conozco tus parcelas, el clima y tus sensores. Puedes escribirme o tocar el micrófono y hablarme. ¿En qué te ayudo hoy?', 'saludo');
      historial.forEach(function (m) { burbuja(m.role, m.text); });
      if (sug) sug.hidden = historial.length > 0;
    }
    function escribiendo() {
      var b = d.createElement('div'); b.className = 'yk-msg yk-bot yk-in';
      b.innerHTML = '<span class="yk-av" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22a7 7 0 0 0 7-7c0-2-1-3.9-3-5.5s-3.5-4-4-6.5c-.5 2.5-2 4.9-4 6.5C6 11.1 5 13 5 15a7 7 0 0 0 7 7z"/></svg></span><div class="yk-txt yk-dots" aria-label="Yaku está escribiendo"><i></i><i></i><i></i></div>';
      log.appendChild(b); log.scrollTop = log.scrollHeight; return b;
    }
    function enviar(texto) {
      texto = (texto || '').trim(); if (!texto || ocupado) return;
      ocupado = true; if (sug) sug.hidden = true;
      burbuja('user', texto, true);
      var previo = historial.slice(-12);
      historial.push({ role: 'user', text: texto }); guardar(historial);
      input.value = ''; ajustar();
      var t = escribiendo();
      fetch(RUTA, {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CFG.csrf },
        body: JSON.stringify({ mensaje: texto, historial: previo })
      }).then(function (r) { return r.json(); }).then(function (j) {
        t.remove();
        var resp = j.respuesta || 'No pude responder ahora. Intenta de nuevo en un momento.';
        burbuja('model', resp, true);
        historial.push({ role: 'model', text: resp }); guardar(historial);
        d.querySelectorAll('[data-yaku]').forEach(function (o) { if (o !== raiz && o.__pintar) o.__pintar(); });
      }).catch(function () {
        t.remove(); burbuja('model', 'No pude conectarme. Revisa tu conexión e intenta de nuevo.', true);
      }).finally(function () { ocupado = false; input.focus(); });
    }
    function ajustar() { input.style.height = 'auto'; input.style.height = Math.min(140, input.scrollHeight) + 'px'; }

    form.addEventListener('submit', function (e) { e.preventDefault(); enviar(input.value); });
    input.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); enviar(input.value); } });
    input.addEventListener('input', ajustar);
    if (sug) sug.addEventListener('click', function (e) { var b = e.target.closest('button'); if (b) enviar(b.textContent); });
    // Dictado por voz (Chrome y Edge). Al terminar de hablar, se envia solo.
    var SR = w.SpeechRecognition || w.webkitSpeechRecognition;
    if (SR) {
      var mic = d.createElement('button'); mic.type = 'button'; mic.className = 'btn yk-mic'; mic.setAttribute('aria-label', 'Hablar con Yaku'); mic.title = 'Hablar';
      mic.innerHTML = ICO_MIC; form.insertBefore(mic, form.querySelector('button[type=submit]'));
      var rec = null;
      mic.addEventListener('click', function () {
        if (rec) { rec.stop(); return; }
        rec = new SR(); rec.lang = 'es-PE'; rec.interimResults = true; rec.continuous = false;
        mic.classList.add('on'); mic.setAttribute('aria-pressed', 'true'); input.placeholder = 'Te escucho...';
        rec.onresult = function (e) { var t = ''; for (var i = 0; i < e.results.length; i++) t += e.results[i][0].transcript; input.value = t; ajustar(); };
        rec.onerror = function (e) { if (e.error === 'not-allowed' && w.MK) MK.toast({ tipo: 'alto', titulo: 'Sin permiso de micrófono', mensaje: 'Permite el micrófono en el navegador para hablar con Yaku.' }); };
        rec.onend = function () { mic.classList.remove('on'); mic.setAttribute('aria-pressed', 'false'); input.placeholder = 'Escribe tu pregunta para Yaku...'; rec = null; if (input.value.trim()) enviar(input.value); };
        rec.start();
      });
    }
    raiz.__pintar = pintar;
    pintar();
  }

  var ICO_MIC = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M19 10v1a7 7 0 0 1-14 0v-1"/><path d="M12 18v4"/></svg>';
  var ICO_PARLANTE = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 5 6 9H2v6h4l5 4V5Z"/><path d="M15.5 8.5a5 5 0 0 1 0 7"/><path d="M19 5a9 9 0 0 1 0 14"/></svg>';
  // Lee en voz alta (sin los simbolos de formato). Un segundo toque lo detiene.
  function leer(texto, boton) {
    var s = w.speechSynthesis;
    if (s.speaking) { s.cancel(); d.querySelectorAll('.yk-hablar.on').forEach(function (b) { b.classList.remove('on'); }); if (boton.classList.contains('on')) return; }
    var u = new SpeechSynthesisUtterance(texto.replace(/[*`#]/g, '').replace(/^\s*[-•]\s*/gm, ''));
    u.lang = 'es-PE'; u.rate = 1.02;
    var voz = s.getVoices().filter(function (v) { return /^es(-|_)/i.test(v.lang); }).sort(function (a, b) { return (/PE|419|MX|US/.test(b.lang) ? 1 : 0) - (/PE|419|MX|US/.test(a.lang) ? 1 : 0); })[0];
    if (voz) u.voice = voz;
    boton.classList.add('on'); u.onend = u.onerror = function () { boton.classList.remove('on'); };
    s.speak(u);
  }

  d.addEventListener('click', function (e) {
    if (e.target.closest('[data-yaku-limpiar]')) {
      if (w.speechSynthesis) w.speechSynthesis.cancel();
      historial = []; guardar(historial);
      d.querySelectorAll('[data-yaku]').forEach(function (o) { if (o.__pintar) o.__pintar(); });
    }
    var t = e.target.closest('[data-yaku-toggle]');
    if (t) {
      var f = d.getElementById('yaku-flotante'); if (!f) return;
      var abrir = f.hidden; f.hidden = !abrir;
      d.querySelectorAll('[data-yaku-toggle]').forEach(function (b) { b.setAttribute('aria-expanded', abrir ? 'true' : 'false'); });
      if (abrir) { var i = f.querySelector('textarea'); if (i) i.focus(); var l = f.querySelector('[data-yaku-log]'); if (l) l.scrollTop = l.scrollHeight; }
    }
  });
  d.addEventListener('keydown', function (e) {
    var f = d.getElementById('yaku-flotante');
    if (e.key === 'Escape' && f && !f.hidden) { f.hidden = true; var b = d.querySelector('.yaku-fab'); if (b) { b.setAttribute('aria-expanded', 'false'); b.focus(); } }
  });

  d.addEventListener('DOMContentLoaded', function () { d.querySelectorAll('[data-yaku]').forEach(iniciar); });
})(window, document);
