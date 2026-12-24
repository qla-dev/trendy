<style>
  table.app-list-table {
    --app-table-text-size: 1rem;
    --app-table-header-size: .86rem;
    --app-table-secondary-size: .86rem;
    font-family: inherit;
  }
  table.app-list-table > thead > tr > th,
  table.app-list-table > tbody > tr > :is(th, td) {
    font: inherit;
    font-size: var(--app-table-text-size);
    line-height: 1.4;
  }
  table.app-list-table > thead > tr > th {
    font-size: var(--app-table-header-size);
    font-weight: 600;
  }
  table.app-list-table > :is(thead, tbody) > tr > :is(th, td) :is(a, .ep-status-button) {
    font-family: inherit;
    font-size: inherit;
  }
  table.app-list-table > tbody > tr > td :is(small, .small, .badge) {
    font-family: inherit;
    font-size: var(--app-table-secondary-size);
    line-height: 1.25;
  }
  table.app-list-table :is(.order-linkage-order-number, .app-table-order-number) {
    color: inherit;
    font: inherit;
    font-weight: 700;
    letter-spacing: .01em;
  }
</style>
