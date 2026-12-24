<div class="card" id="profile-pantheon-account" data-url="{{ route('profile.pantheon.account', $user->id) }}">
  <div class="card-body">
    <h4 class="card-title">Pantheon račun</h4>
    <p data-pantheon-status role="status" class="mb-0"></p>
    <form data-pantheon-form class="mt-1" hidden>
      <label for="profile-pantheon-user" class="form-label">Pantheon korisnik</label>
      <select id="profile-pantheon-user" class="form-select" required></select>
      <button type="submit" class="btn btn-primary mt-1">Sačuvaj vezu</button>
    </form>
  </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const card = document.getElementById('profile-pantheon-account');
  const status = card.querySelector('[data-pantheon-status]');
  const form = card.querySelector('[data-pantheon-form]');
  const select = form.querySelector('select');
  const submit = form.querySelector('button');
  const accountLabel = account => [account.name, account.username, '#' + account.id].filter(Boolean).join(' · ');
  async function refresh(saved = false) {
    status.textContent = 'Učitavanje Pantheon računa…';
    try {
      const response = await fetch(card.dataset.url, {headers: {'Accept': 'application/json'}});
      if (!response.ok) throw new Error('Pantheon račun trenutno nije dostupan.');
      const data = await response.json();
      const label = data.linked ? accountLabel(data.linked) + (data.automatic ? ' (automatski povezan)' : '') : 'Pantheon račun nije povezan.';
      status.textContent = saved ? 'Veza je sačuvana. ' + label : label;
      select.replaceChildren(new Option('Odaberite Pantheon korisnika', ''));
      data.accounts.forEach(account => select.add(new Option(accountLabel(account), account.id)));
      select.value = data.linked?.id ?? '';
      form.hidden = !data.editable;
    } catch (error) {
      status.textContent = error.message;
    }
  }
  const panel = card.closest('[data-profile-panel]');
  const loadWhenOpened = () => {
    if (!panel.hidden) {
      observer.disconnect();
      refresh();
    }
  };
  const observer = new MutationObserver(loadWhenOpened);
  observer.observe(panel, {attributes: true, attributeFilter: ['hidden']});
  loadWhenOpened();
  form.addEventListener('submit', async event => {
    event.preventDefault();
    submit.disabled = true;
    try {
      const response = await fetch(card.dataset.url, {
        method: 'PUT',
        headers: {'Accept':'application/json', 'Content-Type':'application/json', 'X-CSRF-TOKEN': @json(csrf_token())},
        body: JSON.stringify({pantheon_user_id: select.value})
      });
      if (!response.ok) {
        const error = await response.json();
        throw new Error(response.status < 500 && error.message ? error.message : 'Pantheon veza nije sačuvana.');
      }
      await refresh(true);
    } catch (error) {
      status.textContent = error.message;
    } finally {
      submit.disabled = false;
    }
  });
});
</script>
