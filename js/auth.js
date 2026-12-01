"use strict";

// Demo forms validate locally and never store or submit credentials.
document.querySelectorAll("[data-demo-form]").forEach((form) => {
  const password = form.querySelector("#password");
  const confirmation = form.querySelector("#confirm_password");
  const message = document.getElementById("authMessage");
  const toggles = form.querySelectorAll(".toggle-password");

  function validatePasswords() {
    if (confirmation) {
      confirmation.setCustomValidity(
        password.value === confirmation.value ? "" : "Passwords do not match.",
      );
    }
  }

  function hidePasswords() {
    toggles.forEach((button) => {
      const input = document.getElementById(button.dataset.target);
      if (!input) return;
      input.type = "password";
      button.textContent = "Show";
      button.setAttribute("aria-pressed", "false");
    });
  }

  toggles.forEach((button) => {
    button.setAttribute("aria-controls", button.dataset.target);
    button.setAttribute("aria-pressed", "false");
    button.addEventListener("click", () => {
      const input = document.getElementById(button.dataset.target);
      if (!input) return;
      const visible = input.type === "password";
      input.type = visible ? "text" : "password";
      button.textContent = visible ? "Hide" : "Show";
      button.setAttribute("aria-pressed", String(visible));
    });
  });

  form.addEventListener("input", () => {
    validatePasswords();
    message.textContent = "";
  });

  form.addEventListener("reset", () => {
    if (confirmation) confirmation.setCustomValidity("");
    hidePasswords();
  });

  form.addEventListener("submit", (event) => {
    event.preventDefault();
    validatePasswords();
    if (!form.reportValidity()) return;
    form.reset();
    message.textContent =
      "Demo complete. No account was created or signed in. You can explore the dashboard below.";
  });
});
