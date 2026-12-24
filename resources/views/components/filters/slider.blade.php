@props(['id', 'groups', 'apply', 'columnsToggle', 'columnsPanel', 'columnsCollapse' => false])

<div class="plan-filter-slider" data-plan-filter-slider data-apply="{{ $apply }}" data-columns-toggle="{{ $columnsToggle }}" data-columns-panel="{{ $columnsPanel }}">
  <button type="button" class="btn btn-outline-primary btn-sm plan-filter-arrow" data-slider-back aria-label="Prethodni filteri" hidden><i data-feather="chevron-left"></i></button>
  <div class="plan-filter-track" aria-label="Grupe filtera">
    <button type="button" class="btn btn-outline-primary btn-sm plan-filter-chip" id="{{ $columnsToggle }}"
      aria-expanded="false" aria-controls="{{ $columnsPanel }}"
      @if($columnsCollapse) data-bs-toggle="collapse" data-bs-target="#{{ $columnsPanel }}" @endif>
      <i data-feather="columns"></i><span>Filter kolona</span><i data-feather="chevron-down"></i>
    </button>
    @foreach($groups as [$label, $icon, $fields])
      <button type="button" class="btn btn-outline-primary btn-sm plan-filter-chip" data-fields="{{ $fields }}" aria-expanded="false" aria-controls="{{ $id }}">
        <i data-feather="{{ $icon }}"></i><span>{{ $label }}</span><i data-feather="chevron-down"></i>
      </button>
    @endforeach
  </div>
  <button type="button" class="btn btn-outline-primary btn-sm plan-filter-arrow" data-slider-forward aria-label="Sljedeći filteri" hidden><i data-feather="chevron-right"></i></button>
  <div id="{{ $id }}" class="plan-filter-popup" role="region" aria-labelledby="{{ $id }}-label" hidden>
    <div class="d-flex align-items-center justify-content-between gap-1 mb-1">
      <h5 id="{{ $id }}-label" class="mb-0" tabindex="-1"></h5>
      <button type="button" class="btn btn-sm btn-outline-secondary" data-clear-dates hidden>Obriši datume</button>
    </div>
    <div class="row g-1" data-slider-fields></div>
    <button type="button" class="btn btn-primary btn-sm mt-1" data-slider-apply>Primijeni filtere</button>
  </div>
</div>

@once
<script>
document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('[data-plan-filter-slider]').forEach(slider => {
    const track = slider.querySelector('.plan-filter-track');
    const back = slider.querySelector('[data-slider-back]');
    const forward = slider.querySelector('[data-slider-forward]');
    const popup = slider.querySelector('.plan-filter-popup');
    const fields = popup.querySelector('[data-slider-fields]');
    const clearDates = popup.querySelector('[data-clear-dates]');
    const columnsToggle = document.getElementById(slider.dataset.columnsToggle);
    const columnsPanel = document.getElementById(slider.dataset.columnsPanel);
    const layout = slider.closest('.app-list-filter');
    let active = null;
    let originals = [];

    function updateArrows() {
      const max = track.scrollWidth - track.clientWidth;
      back.hidden = forward.hidden = max < 2;
      back.disabled = track.scrollLeft < 2;
      forward.disabled = track.scrollLeft >= max - 2;
    }

    function place() {
      if (!active) return;
      const bounds = slider.getBoundingClientRect();
      const offset = active.getBoundingClientRect().left - bounds.left;
      popup.style.left = Math.max(0, Math.min(offset, bounds.width - popup.offsetWidth)) + 'px';
    }

    function placeColumns() {
      const bounds = layout.getBoundingClientRect();
      const sliderBounds = slider.getBoundingClientRect();
      const button = columnsToggle.getBoundingClientRect();
      const width = Math.min(280, sliderBounds.width);
      const left = Math.max(sliderBounds.left, Math.min(button.left, sliderBounds.right - width));
      columnsPanel.style.setProperty('--column-popup-width', width + 'px');
      columnsPanel.style.setProperty('--column-popup-left', (left - bounds.left) + 'px');
      columnsPanel.style.setProperty('--column-popup-top', (sliderBounds.bottom - bounds.top + 4) + 'px');
    }

    function close(returnFocus = false) {
      if (!active) return;
      for (const [node, marker, className] of originals) {
        node.querySelectorAll('.shared-filter-date').forEach(date => date._flatpickr?.close());
        node.className = className;
        marker.replaceWith(node);
      }
      originals = [];
      popup.hidden = true;
      active.setAttribute('aria-expanded', 'false');
      if (returnFocus) active.focus();
      active = null;
    }

    function closeColumns() {
      if (columnsToggle.getAttribute('aria-expanded') === 'true') columnsToggle.click();
    }

    for (const chip of track.querySelectorAll('[data-fields]')) {
      chip.addEventListener('click', () => {
        if (active === chip) return close(true);
        close();
        closeColumns();
        const selector = chip.dataset.fields;
        const unique = new Set(Array.from(layout.querySelectorAll(selector), field => field.closest('.col-md-3')).filter(Boolean));
        for (const node of unique) {
          const marker = document.createComment('filter');
          node.before(marker);
          originals.push([node, marker, node.className]);
          node.className = node.querySelector('.shared-filter-date') ? 'col-sm-6' : 'col-12';
          fields.append(node);
        }
        if (!originals.length) return;
        active = chip;
        popup.querySelector('h5').textContent = chip.querySelector('span').textContent;
        clearDates.hidden = !fields.querySelector('.shared-filter-date');
        chip.setAttribute('aria-expanded', 'true');
        popup.hidden = false;
        place();
        popup.querySelector('h5').focus();
      });
    }

    clearDates.addEventListener('click', () => fields.querySelectorAll('.shared-filter-date').forEach(date => date._flatpickr?.clear()));
    popup.querySelector('[data-slider-apply]').addEventListener('click', () => {
      close(true);
      document.querySelector(slider.dataset.apply)?.click();
    });
    columnsToggle.addEventListener('click', () => { close(); placeColumns(); });
    back.addEventListener('click', () => track.scrollBy({left: -track.clientWidth * .7, behavior: 'smooth'}));
    forward.addEventListener('click', () => track.scrollBy({left: track.clientWidth * .7, behavior: 'smooth'}));
    track.addEventListener('scroll', () => { updateArrows(); place(); placeColumns(); });
    new ResizeObserver(() => { updateArrows(); place(); placeColumns(); }).observe(slider);
    document.addEventListener('click', event => {
      if (!slider.contains(event.target) && !event.target.closest('.flatpickr-calendar')) close();
      if (!columnsPanel.contains(event.target) && !columnsToggle.contains(event.target)) closeColumns();
    });
    document.addEventListener('keydown', event => {
      if (event.key !== 'Escape' || document.querySelector('.flatpickr-calendar.open') || event.defaultPrevented) return;
      if (active) close(true);
      else if (columnsToggle.getAttribute('aria-expanded') === 'true') {
        closeColumns();
        columnsToggle.focus();
      }
    });
  });
});
</script>
@endonce
