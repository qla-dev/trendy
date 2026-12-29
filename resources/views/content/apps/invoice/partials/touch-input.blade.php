{{--
  FAZA 3: unos na dodir za tablet, po uzoru na prozor vage (confirm-weight).
  WoTouch.keypad({title, help, unit, value, max, maxText})  → Promise<string|null>  (npr. "2,5")
  WoTouch.choose({title, help, options, otherTitle, otherMin}) → Promise<{value, label, text}|null>
  Otkazan unos vraća null.
--}}
@once
<style>
  .wo-touch-overlay {
    position: fixed; inset: 0; z-index: 2000; display: flex; padding: 1rem; overflow-y: auto;
    background: rgba(3, 7, 15, .72); color: #d7e2fa;
  }
  .wo-touch-box {
    width: min(720px, 100%); margin: auto; border-radius: 1.4rem; overflow: hidden;
    border: 1px solid rgba(177, 189, 216, .22); box-shadow: 0 28px 70px rgba(2, 6, 18, .64);
    background: linear-gradient(180deg, #080d17 0%, #0c1422 100%);
  }
  .wo-touch-box.is-wide { width: min(980px, 100%); }
  .wo-touch-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; padding: 1.1rem 1.25rem; border-bottom: 1px solid rgba(177, 189, 216, .12); }
  .wo-touch-title { font-size: 1.5rem; line-height: 1.2; font-weight: 800; color: #9ef7df; }
  .wo-touch-help { font-size: 1.05rem; color: #9fb2d4; margin-top: .3rem; }
  .wo-touch-body { padding: 1.1rem 1.25rem 1.25rem; }
  .wo-touch-overlay button { touch-action: manipulation; font-family: inherit; }
  .wo-touch-close, .wo-touch-back, .wo-touch-clear {
    border: 0; border-radius: .95rem; color: #fff; background: linear-gradient(180deg, #e45842, #b32c1d);
  }
  .wo-touch-close { flex: 0 0 auto; width: 4rem; height: 4rem; font-size: 1.7rem; }
  .wo-touch-screen { display: grid; grid-template-columns: minmax(0, 1fr) 5.35rem; gap: .8rem; margin-bottom: .5rem; }
  .wo-touch-readout {
    display: flex; align-items: flex-end; justify-content: space-between; gap: 1rem; min-height: 6.5rem; padding: 1rem 1.2rem;
    border-radius: 1rem; border: 1px solid rgba(92, 225, 194, .42); background: #07101d;
  }
  .wo-touch-readout strong { min-width: 0; overflow: hidden; font-size: 3.4rem; line-height: 1; font-weight: 700; color: #8cf2d7; }
  .wo-touch-readout span { font-size: 1.2rem; font-weight: 800; color: #dcf8f0; }
  .wo-touch-back { font-size: 1.9rem; }
  .wo-touch-error { min-height: 1.6rem; margin-bottom: .4rem; font-size: 1.05rem; font-weight: 700; color: #ffc47d; }
  .wo-touch-keys { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .8rem; }
  .wo-touch-key {
    min-height: 5rem; border-radius: .95rem; border: 1px solid rgba(177, 189, 216, .16);
    background: linear-gradient(180deg, #162136, #0d1524); color: #e9f2ff; font-size: 1.9rem; font-weight: 600;
  }
  .wo-touch-key:active, .wo-touch-tile:active { background: #22334f; }
  .wo-touch-clear { font-size: 1.15rem; font-weight: 700; }
  .wo-touch-ok {
    grid-column: 4; grid-row: 2 / span 3; border: 0; border-radius: .95rem; color: #ebfff7;
    background: linear-gradient(180deg, #2fc092, #0e7f68); font-size: 2.4rem; font-weight: 600;
  }
  .wo-touch-ok:disabled { opacity: .4; }
  .wo-touch-tiles { display: grid; grid-template-columns: repeat(auto-fit, minmax(13rem, 1fr)); gap: .8rem; }
  .wo-touch-tile {
    min-height: 5.5rem; padding: .8rem 1rem; border-radius: .95rem; border: 1px solid rgba(177, 189, 216, .22);
    background: linear-gradient(180deg, #162136, #0d1524); color: #f3f7ff; font-size: 1.25rem; font-weight: 700; line-height: 1.25;
  }
  .wo-touch-tile.is-other { border-style: dashed; color: #ffc47d; }
  .wo-touch-text { width: 100%; min-height: 7rem; padding: 1rem; border-radius: .95rem; border: 1px solid rgba(92, 225, 194, .42); background: #07101d; color: #f3f7ff; font-size: 1.3rem; }
  .wo-touch-text-ok { width: 100%; min-height: 4.5rem; margin-top: .4rem; border: 0; border-radius: .95rem; color: #ebfff7; background: linear-gradient(180deg, #2fc092, #0e7f68); font-size: 1.5rem; font-weight: 700; }
  @media (max-width: 575.98px), (max-height: 700px) {
    .wo-touch-overlay { padding: .5rem; }
    .wo-touch-top, .wo-touch-body { padding: .8rem .9rem; }
    .wo-touch-title { font-size: 1.2rem; }
    .wo-touch-readout { min-height: 4.8rem; }
    .wo-touch-readout strong { font-size: 2.5rem; }
    .wo-touch-keys, .wo-touch-tiles { gap: .55rem; }
    .wo-touch-key { min-height: 4rem; }
    .wo-touch-tiles { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .wo-touch-tile { min-height: 4.8rem; font-size: 1.05rem; }
  }

  /* Zajednički izgled panela Moj rad i Kontrola kvaliteta na RN-u. */
  .wo-touch-panel { margin: 1.25rem 1.5rem 1.5rem; padding: 1.5rem; border-radius: .75rem; }
  .wo-touch-label { display: block; margin: 1rem 0 .5rem; font-size: 1.05rem; font-weight: 600; }
  .wo-pick-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(15rem, 1fr)); gap: .75rem; }
  .wo-pick {
    display: flex; flex-direction: column; justify-content: center; gap: .2rem; min-height: 5rem; padding: .75rem 1rem; text-align: left;
    border: 2px solid rgba(110, 107, 123, .3); border-radius: .75rem; background: transparent; color: inherit; font-size: 1.1rem; touch-action: manipulation;
  }
  .wo-pick small { font-size: .9rem; opacity: .75; }
  .wo-pick.is-selected { border-color: #28c76f; background: rgba(40, 199, 111, .14); }
  .wo-pick.is-repair:not(.is-selected) { border-color: #ff9f43; }
  .wo-pick:disabled { opacity: .45; }
  .wo-big-btn { display: flex; align-items: center; justify-content: center; gap: .6rem; min-height: 5rem; font-size: 1.2rem; font-weight: 700; touch-action: manipulation; }
  .wo-big-btn[hidden], .wo-pick[hidden] { display: none; }
  .wo-big-btn .fa { font-size: 1.5rem; }
  .wo-touch-swal .swal2-actions button { min-height: 4rem; min-width: 9rem; font-size: 1.15rem; }
  @media (max-width: 767.98px) {
    .wo-touch-panel { margin: .75rem; padding: 1rem; }
    .wo-pick-grid { grid-template-columns: repeat(auto-fill, minmax(9.5rem, 1fr)); gap: .5rem; }
    .wo-pick { font-size: 1rem; }
  }

  /* Prozori „Moj rad” i „Kontrola kvaliteta”: preko cijelog ekrana i uvijek tamni, kao vaga. */
  .wo-dark-modal .modal-content, .wo-dark-modal .modal-body { background: #0b1220; color: #d7e2fa; }
  .wo-dark-modal .modal-body { display: flex; flex-direction: column; }
  .wo-dark-modal .wo-touch-panel { display: flex; flex-direction: column; flex: 1 0 auto; width: 100%; margin: 0; padding-bottom: 0; background: transparent; }
  .wo-dark-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; margin-bottom: 1.25rem; }
  .wo-dark-title { font-weight: 800; font-size: 2rem; line-height: 1.2; color: #9ef7df; }
  .wo-dark-sub { font-size: 1.3rem; color: #9fb2d4; }
  .wo-dark-modal .wo-touch-close { width: 5rem; height: 5rem; font-size: 2.1rem; }
  .wo-dark-actions { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .9rem; position: sticky; bottom: 0; z-index: 1; margin-top: auto; padding: 1.1rem 0 calc(1.1rem + env(safe-area-inset-bottom)); background: #0b1220; box-shadow: 0 -1px 0 rgba(177, 189, 216, .16); }
  .wo-dark-actions .wo-big-btn { min-height: 9rem; font-size: 2rem; line-height: 1.2; border: 0 !important; border-radius: .95rem; color: #fff !important; }
  .wo-dark-actions .wo-big-btn .fa { font-size: 2.5rem; }
  .wo-dark-actions .is-wide { grid-column: 1 / -1; }
  .wo-dark-modal .text-muted { color: #9fb2d4 !important; }
  .wo-dark-modal .text-warning { color: #ffc47d !important; }
  .wo-dark-modal .text-danger { color: #ff8f8f !important; }
  .wo-dark-modal strong { color: #f3f7ff; }
  .wo-dark-modal .wo-touch-label { margin: 1.5rem 0 .75rem; font-size: 1.45rem; color: #d7e2fa; }
  .wo-dark-modal .wo-pick-grid { grid-template-columns: repeat(auto-fill, minmax(17rem, 1fr)); gap: .9rem; }
  .wo-dark-modal .wo-pick { min-height: 7rem; padding: 1rem 1.25rem; border-color: rgba(177, 189, 216, .28); background: linear-gradient(180deg, #162136, #0d1524); color: #d7e2fa; font-size: 1.45rem; line-height: 1.25; }
  .wo-dark-modal .wo-pick small { font-size: 1.15rem; }
  .wo-dark-modal .wo-pick.is-repair { border-color: #ff9f43; }
  .wo-dark-modal .wo-pick.is-selected { border-color: #5ce1c2; background: rgba(92, 225, 194, .2); }
  .wo-dark-modal .badge { font-size: 1.2rem; }
  .wo-dark-modal .badge.bg-light-secondary { background: rgba(177, 189, 216, .18) !important; color: #d7e2fa !important; }
  .wo-dark-modal .badge.bg-light-success { background: rgba(47, 192, 146, .24) !important; color: #8cf2d7 !important; }
  .wo-dark-modal .badge.bg-light-warning { background: rgba(255, 159, 67, .22) !important; color: #ffc47d !important; }
  .wo-dark-modal .badge.bg-light-info { background: rgba(64, 175, 232, .24) !important; color: #9bdcff !important; }
  .wo-dark-modal .badge.bg-light-danger { background: rgba(234, 84, 85, .24) !important; color: #ff9c9d !important; }
  /* Dok server radi: ostala dugmad su blijeda, a kliknuto ostaje jasno i ima spiner. */
  .wo-dark-actions .wo-big-btn:disabled { opacity: .4; }
  .wo-dark-actions .wo-big-btn.is-busy:disabled { opacity: 1; }
  /* Do prvog odgovora servera vidi se samo zaglavlje, bez bljeska svih dugmadi. */
  .wo-touch-loading { display: none; flex: 1 0 auto; flex-direction: column; align-items: center; justify-content: center; gap: 1rem; min-height: 16rem; font-size: 1.45rem; color: #9fb2d4; text-align: center; }
  .wo-touch-loading .fa { font-size: 3rem; }
  .wo-touch-panel.is-loading > .wo-touch-loading { display: flex; }
  .wo-touch-panel.is-loading > :not(.wo-dark-head):not(.wo-touch-loading), .wo-touch-panel.is-loading .wo-dark-head .badge { display: none !important; }
  @media (min-width: 768px) { .wo-dark-modal .wo-touch-panel { max-width: 1300px; margin: 0 auto; padding: 1.75rem 2rem 0; } }
  @media (max-width: 767.98px), (max-height: 720px) {
    .wo-dark-title { font-size: 1.5rem; }
    .wo-dark-sub { font-size: 1.1rem; }
    .wo-dark-modal .wo-touch-close { width: 4rem; height: 4rem; font-size: 1.7rem; }
    .wo-dark-actions .wo-big-btn { min-height: 6.5rem; font-size: 1.4rem; }
    .wo-dark-actions .wo-big-btn .fa { font-size: 1.8rem; }
    .wo-dark-modal .wo-touch-label { margin: 1rem 0 .5rem; font-size: 1.2rem; }
    .wo-dark-modal .wo-pick-grid { grid-template-columns: repeat(auto-fill, minmax(9.5rem, 1fr)); gap: .6rem; }
    .wo-dark-modal .wo-pick { min-height: 5.5rem; padding: .75rem .9rem; font-size: 1.15rem; }
    .wo-dark-modal .wo-pick small { font-size: 1rem; }
    .wo-dark-modal .badge { font-size: 1rem; }
  }
</style>
<script>
  window.WoTouch = (function () {
    function esc(value) {
      return String(value == null ? '' : value).replace(/[&<>"']/g, function (c) {
        return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[c];
      });
    }
    function num(value) {
      var n = parseFloat(String(value == null ? '' : value).replace(',', '.'));
      return isNaN(n) ? 0 : n;
    }

    // Otvara prozor; `finish(rezultat)` ga zatvara i vraća fokus na dugme koje ga je otvorilo.
    function open(options, wide, body, bind) {
      return new Promise(function (resolve) {
        var opener = document.activeElement;
        var overlay = document.createElement('div');
        overlay.className = 'wo-touch-overlay';
        overlay.setAttribute('role', 'dialog');
        overlay.setAttribute('aria-modal', 'true');
        overlay.setAttribute('aria-label', options.title || '');
        overlay.innerHTML = '<div class="wo-touch-box' + (wide ? ' is-wide' : '') + '" tabindex="-1"><div class="wo-touch-top"><div><div class="wo-touch-title">' + esc(options.title) + '</div>'
          + (options.help ? '<div class="wo-touch-help">' + esc(options.help) + '</div>' : '')
          + '</div><button type="button" class="wo-touch-close" data-touch-close aria-label="Zatvori">✕</button></div>'
          + '<div class="wo-touch-body">' + body + '</div></div>';
        var onKey = function (event) {
          if (event.key === 'Escape') { event.preventDefault(); finish(null); }
          else if (overlay.onTouchKey) overlay.onTouchKey(event);
        };
        var finish = function (result) {
          document.removeEventListener('keydown', onKey);
          overlay.remove();
          if (opener && opener.focus && document.contains(opener)) opener.focus({ preventScroll: true });
          resolve(result);
        };
        overlay.addEventListener('click', function (event) { if (event.target.closest('[data-touch-close]')) finish(null); });
        document.addEventListener('keydown', onKey);
        document.body.appendChild(overlay);
        overlay.querySelector('.wo-touch-box').focus();
        bind(overlay, finish);
      });
    }

    function keypad(options) {
      var keys = ['1', '2', '3', 'clear', '4', '5', '6', '7', '8', '9', 'ok', '0', '00', ','];
      var body = '<div class="wo-touch-screen"><div class="wo-touch-readout"><strong data-touch-value aria-live="polite"></strong><span>' + esc(options.unit || 'KOM') + '</span></div>'
        + '<button type="button" class="wo-touch-back" data-touch-key="back" aria-label="Briši zadnju cifru">⌫</button></div>'
        + '<div class="wo-touch-error" data-touch-error role="status"></div><div class="wo-touch-keys">'
        + keys.map(function (key) {
          if (key === 'clear') return '<button type="button" class="wo-touch-key wo-touch-clear" data-touch-key="clear">Poništi</button>';
          if (key === 'ok') return '<button type="button" class="wo-touch-ok" data-touch-key="ok">OK</button>';
          return '<button type="button" class="wo-touch-key" data-touch-key="' + key + '">' + key + '</button>';
        }).join('') + '</div>';

      return open(options, false, body, function (overlay, finish) {
        var value = num(options.value) > 0 ? String(options.value).replace('.', ',') : '0';
        var fresh = true; // prva cifra zamjenjuje ponuđenu vrijednost
        var draw = function () {
          var over = options.max != null && num(value) - num(options.max) > 1e-6;
          overlay.querySelector('[data-touch-value]').textContent = value;
          overlay.querySelector('[data-touch-error]').textContent = over ? (options.maxText || 'Najviše ' + String(options.max).replace('.', ',') + '.') : '';
          overlay.querySelector('.wo-touch-ok').disabled = over;
          return !over;
        };
        var press = function (key) {
          if (key === 'ok') { if (draw()) finish(value.replace(/,$/, '')); return; }
          if (key === 'clear') value = '0';
          else if (key === 'back') value = value.length > 1 ? value.slice(0, -1) : '0';
          else {
            var next = fresh ? '0' : value;
            if (key === ',') { if (next.indexOf(',') < 0) next += ','; }
            else next = next === '0' ? (key === '00' ? '0' : key) : next + key;
            if (/^\d{1,7}(,\d{0,3})?$/.test(next)) value = next;
          }
          fresh = false;
          draw();
        };
        overlay.addEventListener('click', function (event) {
          var button = event.target.closest('[data-touch-key]');
          if (button) press(button.getAttribute('data-touch-key'));
        });
        overlay.onTouchKey = function (event) {
          var key = /^[0-9]$/.test(event.key) ? event.key : ({ ',': ',', '.': ',', Backspace: 'back', Delete: 'clear', Enter: 'ok' })[event.key];
          if (key) { event.preventDefault(); press(key); }
        };
        draw();
      });
    }

    // `options`: [{value, label}]. „Drugo” otvara slobodan tekst; samo tada treba tastatura.
    function choose(options) {
      var body = '<div class="wo-touch-tiles">' + (options.options || []).map(function (option, index) {
          return '<button type="button" class="wo-touch-tile" data-touch-option="' + index + '">' + esc(option.label) + '</button>';
        }).join('') + '<button type="button" class="wo-touch-tile is-other" data-touch-other>✎ Drugo (upiši)</button></div>';
      return open(options, true, body, function (overlay, finish) {
        overlay.addEventListener('click', function (event) {
          var tile = event.target.closest('[data-touch-option]');
          if (tile) { var option = options.options[parseInt(tile.getAttribute('data-touch-option'), 10)]; finish({ value: option.value, label: option.label, text: '' }); return; }
          if (event.target.closest('[data-touch-other]')) {
            overlay.querySelector('.wo-touch-body').innerHTML = '<textarea class="wo-touch-text" maxlength="500" aria-label="' + esc(options.otherTitle || 'Opis') + '" placeholder="' + esc(options.otherTitle || 'Opis') + '"></textarea>'
              + '<div class="wo-touch-error" data-touch-error role="status"></div><button type="button" class="wo-touch-text-ok" data-touch-text-ok>Potvrdi</button>';
            overlay.querySelector('textarea').focus();
          } else if (event.target.closest('[data-touch-text-ok]')) {
            var text = overlay.querySelector('textarea').value.trim();
            if (text.length < (options.otherMin || 1)) { overlay.querySelector('[data-touch-error]').textContent = 'Upišite opis, najmanje ' + (options.otherMin || 1) + ' znaka.'; return; }
            finish({ value: null, label: text, text: text });
          }
        });
      });
    }

    return { keypad: keypad, choose: choose };
  })();
</script>
@endonce
