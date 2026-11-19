/* Soge.dk Lookup — admin: connection test button. */
(function () {
  "use strict";

  var cfg = window.sogeLookupAdmin || {};

  function init() {
    var button = document.getElementById("soge-lookup-test");
    var out = document.getElementById("soge-lookup-test-result");
    if (!button || !out) {
      return;
    }
    button.addEventListener("click", function () {
      button.disabled = true;
      out.textContent = (cfg.i18n && cfg.i18n.testing) || "Testing…";
      fetch((cfg.restUrl || "/wp-json/soge-lookup/v1") + "/test", {
        method: "POST",
        headers: { "X-WP-Nonce": cfg.nonce || "" },
      })
        .then(function (response) {
          return response.json();
        })
        .then(function (payload) {
          out.textContent =
            (payload && payload.message) ||
            (cfg.i18n && cfg.i18n.failed) ||
            "Test failed.";
          out.style.color = payload && payload.ok ? "#00a32a" : "#d63638";
        })
        .catch(function () {
          out.textContent = (cfg.i18n && cfg.i18n.failed) || "Test failed.";
          out.style.color = "#d63638";
        })
        .finally(function () {
          button.disabled = false;
        });
    });
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }
})();
