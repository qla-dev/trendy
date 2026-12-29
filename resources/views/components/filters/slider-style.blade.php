<style>
  .app-list-filter:has(.plan-filter-slider) { position: relative; z-index: 5; }
  .plan-filter-slider {
    display: grid;
    grid-template-columns: 1fr;
    align-items: center;
    position: relative;
    min-width: 0;
    margin: 0 1.5rem 1rem;
    gap: .5rem;
  }
  .plan-filter-slider:has([data-slider-back]:not([hidden])) { grid-template-columns: auto minmax(0, 1fr) auto; }
  .plan-filter-track { display: flex; gap: .5rem; overflow-x: auto; scrollbar-width: none; padding: .25rem; }
  .plan-filter-track::-webkit-scrollbar { display: none; }
  .plan-filter-chip, .plan-filter-arrow { display: inline-flex; align-items: center; justify-content: center; gap: .4rem; flex: none; white-space: nowrap; }
  .plan-filter-chip[aria-expanded="true"] { color: var(--bs-white, #fff); background: var(--bs-primary, #495b73); }
  .plan-filter-arrow { width: 2rem; height: 2rem; padding: 0; }
  .plan-filter-popup, .plan-columns-popup {
    position: absolute;
    z-index: 20;
    border: 1px solid #d8d6de;
    border-radius: .6rem;
    background: #fff;
    box-shadow: 0 .3rem 1rem rgba(34, 41, 47, .15);
  }
  .plan-filter-popup { top: calc(100% + .25rem); width: min(30rem, 100%); padding: 1rem; }
  .plan-columns-popup {
    top: var(--column-popup-top, 100%);
    left: var(--column-popup-left, 0);
    width: var(--column-popup-width, min(280px, 100%));
    max-height: min(60vh, 30rem);
    overflow: auto;
    padding: 1rem;
  }
  .plan-columns-popup .production-plan-column-options { grid-template-columns: 1fr; gap: .65rem; }
  :is(.dark-layout, .semi-dark-layout) :is(.plan-filter-popup, .plan-columns-popup) { background: #283046; border-color: #404968; }
</style>
