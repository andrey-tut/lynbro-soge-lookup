/* Soge.dk Lookup — frontend form handler.
 * Progressive enhancement: intercepts the lookup form submit and fetches the
 * server-rendered result HTML from this site's own REST proxy. The Soge.dk
 * API key never reaches the browser.
 */
(function () {
  "use strict";

  var cfg = window.sogeLookup || {};

  function renderNotice(box, message) {
    var div = document.createElement("div");
    div.className = "soge-lookup-notice soge-lookup-notice-error";
    div.textContent = message;
    box.innerHTML = "";
    box.appendChild(div);
  }

  function onSubmit(widget) {
    return function (event) {
      event.preventDefault();
      var input = widget.querySelector('input[name="soge_q"]');
      var box = widget.querySelector(".soge-lookup-result");
      var button = widget.querySelector(".soge-lookup-button");
      if (!input || !box) {
        return;
      }
      var q = (input.value || "").trim();
      if (!q) {
        renderNotice(
          box,
          (cfg.i18n && cfg.i18n.empty) || "Please enter a value first.",
        );
        return;
      }
      var type =
        widget.getAttribute("data-soge-type") === "company"
          ? "company"
          : "vehicle";
      box.innerHTML =
        '<div class="soge-lookup-notice soge-lookup-loading">' +
        ((cfg.i18n && cfg.i18n.searching) || "Searching…") +
        "</div>";
      if (button) {
        button.disabled = true;
      }

      var params =
        "type=" + encodeURIComponent(type) + "&q=" + encodeURIComponent(q);
      // rest_url() may already be the plain-permalink form
      // (…/index.php?rest_route=/soge-lookup/v1), so pick the right separator
      // instead of hard-coding "?" — otherwise the URL gets two of them.
      var base = cfg.restUrl || "/wp-json/soge-lookup/v1";
      var url =
        base + "/lookup" + (base.indexOf("?") === -1 ? "?" : "&") + params;
      var fallbackUrl = cfg.restFallback ? cfg.restFallback + "&" + params : "";
      var headers = {};
      if (cfg.nonce) {
        headers["X-WP-Nonce"] = cfg.nonce;
      }

      function fetchJson(target) {
        return fetch(target, { headers: headers }).then(function (response) {
          return response.json();
        });
      }

      fetchJson(url)
        .catch(function () {
          // Some hosts serve cached HTML for /wp-json to anonymous visitors —
          // retry through the ?rest_route= form before giving up.
          if (!fallbackUrl) {
            throw new Error("no fallback");
          }
          return fetchJson(fallbackUrl);
        })
        .then(function (payload) {
          if (payload && typeof payload.html === "string") {
            // The HTML is rendered and escaped server-side by this plugin.
            box.innerHTML = payload.html;
            loadLiveSections(box);
          } else if (payload && payload.message) {
            renderNotice(box, payload.message);
          } else {
            renderNotice(box, (cfg.i18n && cfg.i18n.error) || "Lookup failed.");
          }
        })
        .catch(function () {
          renderNotice(box, (cfg.i18n && cfg.i18n.error) || "Lookup failed.");
        })
        .finally(function () {
          if (button) {
            button.disabled = false;
          }
        });
    };
  }

  /**
   * Fill any live-section placeholders left by a rendered vehicle card.
   * These come from external registries and take seconds, so the card is shown
   * first and this runs afterwards.
   */
  function loadLiveSections(root) {
    var boxes = (root || document).querySelectorAll(
      ".soge-lookup-live[data-soge-live]:not([data-soge-live-done])",
    );
    Array.prototype.forEach.call(boxes, function (box) {
      box.setAttribute("data-soge-live-done", "1");
      var q = box.getAttribute("data-soge-live");
      if (!q) {
        return;
      }
      var base = cfg.restUrl || "/wp-json/soge-lookup/v1";
      var url =
        base +
        "/details" +
        (base.indexOf("?") === -1 ? "?" : "&") +
        "q=" +
        encodeURIComponent(q);
      var headers = {};
      if (cfg.nonce) {
        headers["X-WP-Nonce"] = cfg.nonce;
      }
      var fallback =
        (cfg.restFallback || "").replace("/lookup", "/details") +
        "&q=" +
        encodeURIComponent(q);

      fetch(url, { headers: headers, credentials: "same-origin" })
        .then(function (r) {
          return r.json();
        })
        .catch(function () {
          if (!cfg.restFallback) {
            throw new Error("no fallback");
          }
          return fetch(fallback, {
            headers: headers,
            credentials: "same-origin",
          }).then(function (r) {
            return r.json();
          });
        })
        .then(function (payload) {
          if (payload && payload.html) {
            // Server-rendered and escaped by this plugin.
            box.innerHTML = payload.html;
          }
        })
        .catch(function () {
          /* Live extras are optional — stay silent. */
        });
    });
  }

  function init() {
    loadLiveSections(document);
    var widgets = document.querySelectorAll(
      ".soge-lookup-widget[data-soge-type]",
    );
    Array.prototype.forEach.call(widgets, function (widget) {
      var form = widget.querySelector(".soge-lookup-form");
      if (form && !form.dataset.sogeBound) {
        form.dataset.sogeBound = "1";
        form.addEventListener("submit", onSubmit(widget));
      }
    });
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }
})();
