"use strict";

// Register and login forms. They check the input, then send it to the PHP backend.
document.querySelectorAll("[data-auth-form]").forEach((form) => {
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

  // Shown on the login page right after a successful registration.
  if (new URLSearchParams(window.location.search).has("registered")) {
    message.textContent = "Account created. Please log in.";
  }

  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    validatePasswords();
    if (!form.reportValidity()) return;

    // Field ids on the page -> field names the server expects.
    const data = {
      email: form.querySelector("#email").value,
      password: password.value,
    };
    if (confirmation) {
      data.full_name = form.querySelector("#fullname").value;
      data.confirm_password = confirmation.value;
    }

    const button = form.querySelector('button[type="submit"]');
    button.disabled = true;
    try {
      await TrackerApi.request(form.dataset.endpoint, "POST", data);
      // Registered -> go log in. Logged in -> go to the dashboard.
      window.location.href = confirmation
        ? "login.html?registered=1"
        : "dashboard.html";
    } catch (error) {
      message.textContent = error.message;
      button.disabled = false;
    }
  });
});
