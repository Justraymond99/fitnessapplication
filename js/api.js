"use strict";

// Shared helper for talking to the PHP backend in /api (replaces the old localStorage code).
// Every page loads this file first, then its own script.
const TrackerApi = {
  csrfToken: "",
  loggedIn: false,

  // Asks the server "who am I?" and gets the CSRF token. Runs once per page.
  ready: null,

  start() {
    this.ready = fetch("api/session.php", { credentials: "same-origin" })
      .then((response) => response.json())
      .then((data) => {
        this.csrfToken = data.csrf_token;
        this.loggedIn = data.logged_in;
      })
      .catch(() => {
        // Backend not running. Pages show their own error when a request fails.
      });
  },

  // Sends a request and returns the parsed JSON. Throws an Error whose
  // .status is the HTTP code and .messages is a list of readable messages.
  async request(path, method = "GET", body = undefined, isRetry = false) {
    await this.ready;
    const options = {
      method: method,
      credentials: "same-origin",
      headers: { "X-CSRF-Token": this.csrfToken },
    };
    if (body !== undefined) {
      options.headers["Content-Type"] = "application/json";
      options.body = JSON.stringify(body);
    }

    let response;
    let data;
    try {
      response = await fetch("api/" + path, options);
      data = await response.json();
    } catch {
      throw this.makeError(0, [
        "Could not reach the server. Make sure the PHP server is running.",
      ]);
    }
    if (response.status === 403 && !isRetry) {
      // The token is out of date (for example, you logged in again in another tab).
      // Get a fresh one and try the same request once more.
      this.start();
      return this.request(path, method, body, true);
    }
    if (!response.ok || !data.ok) {
      throw this.makeError(response.status, data.errors || ["Request failed."]);
    }
    if (data.csrf_token) this.csrfToken = data.csrf_token;
    return data;
  },

  makeError(status, messages) {
    const error = new Error(messages.join(" "));
    error.status = status;
    error.messages = messages;
    return error;
  },

  // Puts a "please log in" message with a link inside an element.
  showLoginPrompt(element) {
    element.textContent = "Please ";
    const link = document.createElement("a");
    link.href = "login.html";
    link.textContent = "log in";
    link.style.color = "var(--accent)";
    element.appendChild(link);
    element.appendChild(document.createTextNode(" to use this feature."));
  },

  // Replaces the "Login" link in the navigation bar with "Logout" when signed in.
  async updateNav() {
    await this.ready;
    const link = document.querySelector('.nav-links a[href="login.html"]');
    if (!link || !this.loggedIn) return;
    link.textContent = "Logout";
    link.removeAttribute("aria-current");
    link.addEventListener("click", async (event) => {
      event.preventDefault();
      try {
        await this.request("logout.php", "POST", {});
      } catch {
        // Stay on the page. Sending the user away would look like a logout that did not happen.
        link.textContent = "Logout failed. Try again";
        return;
      }
      window.location.href = "login.html";
    });
  },
};

TrackerApi.start();
TrackerApi.updateNav();
