export function TokenIcon() {
  return <svg className="scan-token-icon" width="22" height="22" viewBox="0 0 24 24" aria-hidden="true">
    <circle cx="12" cy="12" r="10" fill="var(--accent-bg)" stroke="var(--accent-line)" strokeWidth="1.5" />
    <circle cx="12" cy="12" r="8.25" fill="none" stroke="var(--accent-line)" strokeWidth=".6" opacity=".5" />
    <path d="M5.9 17.1 12 6.4l6.1 10.7h-.6L12.35 8l-5 8.6H8.8l-.3.5H5.9Zm3.2 0 3.2-5.55.55.95-2.4 4.1h4.65l.3.5H9.1Z"
      fill="currentColor" stroke="currentColor" strokeWidth=".55" strokeLinejoin="round" />
  </svg>;
}
