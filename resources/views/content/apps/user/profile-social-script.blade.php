<script>
document.addEventListener('DOMContentLoaded', () => {
  const nonce = @json($socialChallenge);
  const status = document.getElementById('profile-social-status');
  const google = document.querySelector('[data-social-provider="google"]');
  const apple = document.querySelector('[data-social-provider="apple"]');
  let linking = false;

  function loadProvider(url) {
    return new Promise((resolve, reject) => {
      const script = document.createElement('script');
      script.src = url;
      script.onload = resolve;
      script.onerror = () => reject(new Error('Povezivanje trenutno nije dostupno. Osvježite profil i pokušajte ponovo.'));
      document.head.append(script);
    });
  }

  async function link(element, token) {
    if (linking) return;
    linking = true;
    status.textContent = 'Povezivanje računa…';
    try {
      const response = await fetch(element.dataset.linkUrl, {
        method: 'POST',
        headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token())},
        body: JSON.stringify({identity_token: token})
      });
      const result = await response.json();
      if (!response.ok) throw new Error(result.message || 'Povezivanje nije uspjelo.');
      location.assign(@json(route('profile.show', ['tab' => 'connections'])));
    } catch (error) {
      status.textContent = error.message;
    } finally {
      linking = false;
    }
  }

  if (google) {
    const button = google.firstElementChild;
    async function prepareGoogle() {
      if (button.disabled) return;
      button.disabled = true;
      try {
        await loadProvider('https://accounts.google.com/gsi/client');
        window.google.accounts.id.initialize({
          client_id: @json(config('services.google.web_client_id')),
          nonce,
          callback: response => link(google, response.credential)
        });
        window.google.accounts.id.renderButton(google, {theme: 'outline', size: 'large', text: 'continue_with'});
        button.remove();
      } catch (error) {
        status.textContent = error.message;
        button.disabled = false;
      }
    }
    button.addEventListener('click', prepareGoogle);
    const observer = new IntersectionObserver(entries => {
      if (entries.some(entry => entry.isIntersecting)) {
        observer.disconnect();
        prepareGoogle();
      }
    });
    observer.observe(google);
  }

  if (apple) {
    const button = apple.firstElementChild;
    const appleReady = loadProvider('https://appleid.cdn-apple.com/appleauth/static/jsapi/appleid/1/en_US/appleid.auth.js').then(() => {
      window.AppleID.auth.init({
        clientId: @json(config('services.apple.web_client_id')),
        redirectURI: @json(config('services.apple.web_redirect_uri')),
        nonce,
        usePopup: true
      });
      return true;
    }).catch(error => {
      status.textContent = error.message;
      return false;
    });
    button.disabled = true;
    appleReady.then(ready => { button.disabled = !ready; });
    button.addEventListener('click', async () => {
      button.disabled = true;
      try {
        const response = await window.AppleID.auth.signIn();
        await link(apple, response.authorization.id_token);
      } catch (_) {
        status.textContent = 'Povezivanje s Apple računom je prekinuto. Pokušajte ponovo.';
      } finally {
        button.disabled = false;
      }
    });
  }
});
</script>
