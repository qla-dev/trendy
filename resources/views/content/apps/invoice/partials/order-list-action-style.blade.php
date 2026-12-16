  .wo-eye-action {
    width: 32px;
    height: 32px;
    border: 1px solid #96a0b5;
    border-radius: 8px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: #6e6b7b;
    background-color: transparent;
    transition: all 0.2s ease;
  }

  .wo-eye-action svg {
    width: 16px;
    height: 16px;
  }

  .wo-eye-action svg * {
    stroke: currentColor;
  }

  .wo-eye-action:not(:disabled):hover,
  .wo-eye-action:not(:disabled):focus {
    color: #42526e;
    border-color: #42526e;
    background-color: rgba(66, 82, 110, 0.08);
  }

  .wo-eye-action:focus-visible {
    outline: none;
    box-shadow: 0 0 0 0.2rem rgba(66, 82, 110, 0.18);
  }
