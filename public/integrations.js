/**
 * Lynbro Soge Lookup — form-prefill engine.
 *
 * The visitor types a Danish plate/VIN and/or a CVR, and the matching target
 * fields on the page are filled from the structured /data REST route — vehicle
 * details from DMR, company details from CVR.
 *
 * Two-tier target resolution per role:
 *   1. Explicit map — CSS selectors the site owner set on the [soge_prefill]
 *      widget (data-soge-map). Always wins.
 *   2. Auto-target (opt-in) — known-plugin adapters (WooCommerce billing,
 *      WPForms/Gravity/Fluent/Formidable/EDD address fields) plus a scored
 *      generic matcher (autocomplete token > label > name/id > placeholder).
 *
 * Values are written through the native input setter and input+change+blur
 * events, so plain DOM forms, jQuery-validated forms (CF7/WPForms/Gravity/
 * Fluent/Forminator/Formidable), Backbone forms (Ninja) and React forms
 * (WooCommerce Checkout Block) all accept the value on submit. No dependencies.
 *
 * @package SogeLookup
 */
(function () {
  "use strict";

  var cfg = window.sogeLookupData || {};
  var i18n = cfg.i18n || {};
  var BOUND = "sogePrefillBound";

  /* ------------------------------------------------------------------ *
   * Value writing — framework-agnostic.
   * ------------------------------------------------------------------ */

  function nativeSet(el, value) {
    var proto =
      "TEXTAREA" === el.tagName
        ? window.HTMLTextAreaElement.prototype
        : "SELECT" === el.tagName
          ? window.HTMLSelectElement.prototype
          : window.HTMLInputElement.prototype;
    var desc = Object.getOwnPropertyDescriptor(proto, "value");
    if (desc && desc.set) {
      desc.set.call(el, value);
    } else {
      el.value = value;
    }
  }

  /** Write a value React/Backbone-safely and fire the events frameworks need. */
  function setValue(el, value) {
    if (!el || value === null || typeof value === "undefined" || value === "") {
      return false;
    }
    nativeSet(el, value);
    el.dispatchEvent(new Event("input", { bubbles: true }));
    el.dispatchEvent(new Event("change", { bubbles: true }));
    // blur runs keyup/blur-based validators (Fluent, Gravity) and is harmless.
    el.dispatchEvent(new Event("blur", { bubbles: true }));
    return true;
  }

  function $(sel, root) {
    try {
      return (root || document).querySelector(sel);
    } catch (e) {
      return null;
    }
  }
  function $all(sel, root) {
    try {
      return Array.prototype.slice.call(
        (root || document).querySelectorAll(sel),
      );
    } catch (e) {
      return [];
    }
  }

  function fold(s) {
    return (s || "")
      .toString()
      .toLowerCase()
      .normalize("NFKD")
      .replace(/[̀-ͯ]/g, "");
  }

  /* ------------------------------------------------------------------ *
   * WooCommerce Checkout Block — set billing via the data store when present.
   * Country/state comboboxes reject DOM writes, so the store is the only safe
   * path for those; company/address/postcode/city also go through it cleanly.
   * ------------------------------------------------------------------ */

  function wooBlockSetBilling(data) {
    if (!window.wp || !wp.data || !wp.data.dispatch) {
      return false;
    }
    var store = wp.data.dispatch("wc/store/cart");
    if (!store || typeof store.setBillingAddress !== "function") {
      return false;
    }
    // Pass a full address object; partial writes can revert other fields.
    var addr = {};
    if (data.name) addr.company = data.name;
    if (data.street) addr.address_1 = data.street;
    if (data.city) addr.city = data.city;
    if (data.postcode) addr.postcode = data.postcode;
    // Company lookups are Danish by definition.
    addr.country = "DK";
    if (!Object.keys(addr).length) {
      return false;
    }
    try {
      store.setBillingAddress(addr);
      return true;
    } catch (e) {
      return false;
    }
  }

  /* ------------------------------------------------------------------ *
   * Known-plugin adapters for COMPANY/ADDRESS composite fields.
   * Each returns a role -> element map for fields present on the page.
   * (Vehicle roles have no standard fields, so they rely on the generic
   * matcher or an explicit selector map.)
   * ------------------------------------------------------------------ */

  var COMPANY_ADAPTERS = [
    {
      id: "woocommerce",
      test: function () {
        return !!cfg.woo;
      },
      map: function () {
        // Classic ids use underscores, the Checkout Block uses hyphens.
        return {
          name: "#billing_company, #billing-company",
          street: "#billing_address_1, #billing-address_1",
          postcode: "#billing_postcode, #billing-postcode",
          city: "#billing_city, #billing-city",
        };
      },
    },
    {
      id: "wpforms",
      test: function () {
        return !!$(".wpforms-field-address");
      },
      map: function () {
        return {
          street: ".wpforms-field-address-address1",
          postcode: ".wpforms-field-address-postal",
          city: ".wpforms-field-address-city",
        };
      },
    },
    {
      id: "gravityforms",
      test: function () {
        return !!$(".ginput_container_address");
      },
      map: function () {
        return {
          street: '.ginput_container_address [id$="_1"]',
          city: '.ginput_container_address [id$="_3"]',
          postcode: '.ginput_container_address [id$="_5"]',
        };
      },
    },
    {
      id: "fluentform",
      test: function () {
        return !!$('input[name$="[address_line_1]"]');
      },
      map: function () {
        return {
          street: 'input[name$="[address_line_1]"]',
          city: 'input[name$="[city]"]',
          postcode: 'input[name$="[zip]"]',
        };
      },
    },
    {
      id: "formidable",
      test: function () {
        return !!$('input[id$="-line1"]');
      },
      map: function () {
        return {
          street: 'input[id$="-line1"]',
          city: 'input[id$="-city"]',
          postcode: 'input[id$="-zip"]',
        };
      },
    },
    {
      id: "edd",
      test: function () {
        return !!$("#edd-card-address");
      },
      map: function () {
        return {
          street: "#edd-card-address",
          city: "#edd-card-city",
          postcode: "#edd-card-zip",
        };
      },
    },
  ];

  /* ------------------------------------------------------------------ *
   * Generic scored matcher — for theme/HTML forms and vehicle roles.
   * ------------------------------------------------------------------ */

  var KEYWORDS = {
    // company
    name: [
      "virksomhed",
      "firma",
      "firmanavn",
      "selskab",
      "company",
      "organization",
      "organisation",
      "business",
    ],
    cvr: ["cvr", "cvrnr", "cvrnummer", "vat", "momsnr", "senr"],
    vat: ["vat", "moms", "momsnr"],
    street: [
      "adresse",
      "vejnavn",
      "gade",
      "gadenavn",
      "street",
      "address",
      "addr",
    ],
    postcode: ["postnr", "postnummer", "postal", "postcode", "zip", "zipcode"],
    city: ["by", "bynavn", "postdistrikt", "city", "town"],
    // vehicle
    make: ["maerke", "mrke", "make", "brand", "bilmaerke", "fabrikat"],
    model: ["model", "modell", "bilmodel"],
    variant: ["variant", "udgave"],
    plate: [
      "nummerplade",
      "regnr",
      "registrering",
      "reg",
      "plate",
      "license",
      "nummerplade",
    ],
    vin: ["stelnummer", "vin", "chassis", "stelnr"],
    fuel: ["braendstof", "drivkraft", "fuel", "brndstof"],
    model_year: ["aargang", "argang", "modelaar", "modelyear", "year", "aar"],
    first_registration: [
      "foersteregistrering",
      "firstregistration",
      "indregistrering",
    ],
  };
  var AUTOCOMPLETE = {
    name: "organization",
    street: "street-address",
    postcode: "postal-code",
    city: "address-level2",
  };

  function genericMatch(role, root) {
    var kws = KEYWORDS[role] || [];
    if (!kws.length) {
      return null;
    }
    var wantAc = AUTOCOMPLETE[role];
    var inputs = $all(
      "input:not([type=hidden]):not([type=submit]):not([type=button]):not([type=checkbox]):not([type=radio]), textarea",
      root,
    );
    var best = null;
    var bestScore = 0;
    inputs.forEach(function (el) {
      if (el.value || el.readOnly || el.disabled) {
        return;
      }
      var score = 0;
      if (el.getAttribute("data-soge-fill") === role) {
        score += 200;
      }
      var ac = fold(el.getAttribute("autocomplete"));
      if (wantAc && ac.split(/\s+/).indexOf(wantAc) !== -1) {
        score += 100;
      }
      var labelText = "";
      if (el.labels && el.labels[0]) {
        labelText += " " + el.labels[0].textContent;
      }
      labelText += " " + (el.getAttribute("aria-label") || "");
      var wrapLabel = el.closest ? el.closest("label") : null;
      if (wrapLabel) {
        labelText += " " + wrapLabel.textContent;
      }
      labelText = fold(labelText);
      if (
        kws.some(function (k) {
          return labelText.indexOf(k) !== -1;
        })
      ) {
        score += 40;
      }
      var nameId = fold((el.name || "") + " " + (el.id || ""));
      if (
        kws.some(function (k) {
          return nameId.indexOf(k) !== -1;
        })
      ) {
        score += 25;
      }
      if (
        kws.some(function (k) {
          return fold(el.placeholder).indexOf(k) !== -1;
        })
      ) {
        score += 10;
      }
      if (score > bestScore) {
        bestScore = score;
        best = el;
      }
    });
    return bestScore >= 25 ? best : null;
  }

  /* ------------------------------------------------------------------ *
   * Fill a whole record: explicit map first, then auto-target.
   * ------------------------------------------------------------------ */

  function fillSelector(selector, value, root) {
    if (
      !selector ||
      value === null ||
      typeof value === "undefined" ||
      value === ""
    ) {
      return 0;
    }
    var n = 0;
    $all(selector, root).forEach(function (el) {
      if (setValue(el, value)) {
        n++;
      }
    });
    return n;
  }

  function fillRecord(type, data, explicitMap, opts) {
    opts = opts || {};
    var filled = 0;
    var root = opts.root || document;
    var explicitDone = {};

    // 1. Explicit selector map (from the widget attributes). Track which roles
    //    it actually filled, so a bad/missed selector doesn't block auto-target.
    Object.keys(explicitMap || {}).forEach(function (role) {
      var n = fillSelector(explicitMap[role], data[role], root);
      if (n > 0) {
        explicitDone[role] = true;
      }
      filled += n;
    });

    if (!opts.autoTarget) {
      return filled;
    }

    // 2a. WooCommerce Checkout Block store (company only).
    if ("company" === type && cfg.woo) {
      if (wooBlockSetBilling(data)) {
        filled += 1;
      }
    }

    // 2b. Known-plugin adapters (company/address composite fields).
    if ("company" === type) {
      COMPANY_ADAPTERS.forEach(function (ad) {
        if (!ad.test()) {
          return;
        }
        var m = ad.map();
        Object.keys(m).forEach(function (role) {
          if (data[role]) {
            filled += fillSelector(m[role], data[role], root);
          }
        });
      });
    }

    // 2c. Generic scored matcher for every role we have a value for.
    Object.keys(data).forEach(function (role) {
      if (!data[role] || "boolean" === typeof data[role]) {
        return;
      }
      // Skip only roles an explicit selector actually filled.
      if (explicitDone[role]) {
        return;
      }
      var el = genericMatch(role, root);
      if (el && setValue(el, data[role])) {
        filled += 1;
      }
    });

    return filled;
  }

  /* ------------------------------------------------------------------ *
   * REST /data request.
   * ------------------------------------------------------------------ */

  function dataUrl(type, q, useFallback) {
    var base = useFallback ? cfg.dataFallback : cfg.dataUrl;
    var sep = base.indexOf("?") === -1 ? "?" : "&";
    return (
      base +
      sep +
      "type=" +
      encodeURIComponent(type) +
      "&q=" +
      encodeURIComponent(q)
    );
  }

  function request(type, q) {
    var headers = { Accept: "application/json" };
    if (cfg.nonce) {
      headers["X-WP-Nonce"] = cfg.nonce;
    }
    return fetch(dataUrl(type, q, false), {
      method: "GET",
      credentials: "same-origin",
      headers: headers,
    })
      .then(function (r) {
        return r.json();
      })
      .catch(function () {
        return fetch(dataUrl(type, q, true), {
          method: "GET",
          credentials: "same-origin",
          headers: headers,
        }).then(function (r) {
          return r.json();
        });
      });
  }

  function setStatus(widget, text, variant) {
    var box =
      widget.querySelector(".soge-prefill-status") ||
      widget.querySelector(".soge-fitment-result");
    if (!box) {
      return;
    }
    box.textContent = text || "";
    box.className =
      (box.classList.contains("soge-fitment-result")
        ? "soge-fitment-result "
        : "") +
      "soge-prefill-status" +
      (text ? " soge-prefill-status--" + (variant || "info") : "");
  }

  /* ------------------------------------------------------------------ *
   * [soge_prefill] widget flow.
   * ------------------------------------------------------------------ */

  function lookup(widget, type) {
    var input = widget.querySelector('[data-soge-input="' + type + '"]');
    var btn = widget.querySelector('[data-soge-lookup="' + type + '"]');
    if (!input) {
      return;
    }
    var q = (input.value || "").trim();
    if ("" === q) {
      setStatus(widget, i18n.empty || "", "error");
      input.focus();
      return;
    }

    var explicitMap = {};
    try {
      var raw = JSON.parse(widget.getAttribute("data-soge-map") || "{}");
      explicitMap = raw[type] || {};
    } catch (e) {
      explicitMap = {};
    }
    var autoTarget = widget.getAttribute("data-soge-auto") !== "0";

    if (btn) {
      btn.disabled = true;
    }
    setStatus(widget, i18n.searching || "", "info");

    request(type, q)
      .then(function (res) {
        if (btn) {
          btn.disabled = false;
        }
        if (!res || !res.ok || !res.data) {
          setStatus(widget, (res && res.message) || i18n.error || "", "error");
          return;
        }
        var data = res.data;
        var filled = fillRecord(type, data, explicitMap, {
          autoTarget: autoTarget,
        });
        var label =
          "vehicle" === type
            ? data.title || i18n.vehicleFound || ""
            : data.name || i18n.companyFound || "";
        setStatus(
          widget,
          label || (filled ? "" : i18n.error || ""),
          label || filled ? "success" : "error",
        );
        widget.dispatchEvent(
          new CustomEvent("soge:prefilled", {
            bubbles: true,
            detail: { type: type, data: data, filled: filled },
          }),
        );
        document.dispatchEvent(
          new CustomEvent("soge_lookup_" + type, { detail: data }),
        );
      })
      .catch(function () {
        if (btn) {
          btn.disabled = false;
        }
        setStatus(widget, i18n.error || "", "error");
      });
  }

  /* ------------------------------------------------------------------ *
   * WooCommerce product "fits your car?" flow.
   * ------------------------------------------------------------------ */

  function fitment(widget) {
    var input = widget.querySelector('[data-soge-input="vehicle"]');
    var btn = widget.querySelector('[data-soge-lookup="vehicle"]');
    if (!input) {
      return;
    }
    var q = (input.value || "").trim();
    if ("" === q) {
      setStatus(widget, i18n.empty || "", "error");
      input.focus();
      return;
    }
    var makes = [];
    try {
      makes = JSON.parse(widget.getAttribute("data-soge-makes") || "[]");
    } catch (e) {
      makes = [];
    }
    if (btn) {
      btn.disabled = true;
    }
    setStatus(widget, i18n.searching || "", "info");

    request("vehicle", q)
      .then(function (res) {
        if (btn) {
          btn.disabled = false;
        }
        if (!res || !res.ok || !res.data) {
          setStatus(widget, (res && res.message) || i18n.error || "", "error");
          return;
        }
        var data = res.data;
        var carLabel =
          data.title || (data.make || "") + " " + (data.model || "");
        var verdict;
        var variant;
        if (!makes.length) {
          // Shop hasn't tagged this product with a make — just show the car.
          verdict = (i18n.yourCar || "%s").replace("%s", carLabel.trim());
          variant = "info";
        } else {
          var carMake = fold(data.make);
          var hit = makes.some(function (m) {
            return fold(m) === carMake;
          });
          verdict = hit
            ? (i18n.fits || "%s — looks like a match").replace(
                "%s",
                carLabel.trim(),
              )
            : (i18n.mayNotFit || "%s — may not fit this part").replace(
                "%s",
                carLabel.trim(),
              );
          variant = hit ? "success" : "error";
        }
        setStatus(widget, verdict, variant);
        widget.dispatchEvent(
          new CustomEvent("soge:fitment", {
            bubbles: true,
            detail: { data: data, makes: makes },
          }),
        );
        document.dispatchEvent(
          new CustomEvent("soge_lookup_vehicle", { detail: data }),
        );
      })
      .catch(function () {
        if (btn) {
          btn.disabled = false;
        }
        setStatus(widget, i18n.error || "", "error");
      });
  }

  /* ------------------------------------------------------------------ *
   * Binding.
   * ------------------------------------------------------------------ */

  function bindWidget(widget, handler) {
    if (!widget || widget.dataset[BOUND]) {
      return;
    }
    widget.dataset[BOUND] = "1";
    widget.querySelectorAll("[data-soge-lookup]").forEach(function (btn) {
      btn.addEventListener("click", function (e) {
        e.preventDefault();
        handler(widget, btn.getAttribute("data-soge-lookup"));
      });
    });
    widget.querySelectorAll("[data-soge-input]").forEach(function (input) {
      input.addEventListener("keydown", function (e) {
        if ("Enter" === e.key) {
          e.preventDefault();
          handler(widget, input.getAttribute("data-soge-input"));
        }
      });
    });
  }

  function boot() {
    $all(".soge-prefill").forEach(function (w) {
      bindWidget(w, lookup);
    });
    $all(".soge-fitment").forEach(function (w) {
      bindWidget(w, function (widget) {
        fitment(widget);
      });
    });
    var obs = new MutationObserver(function () {
      $all(".soge-prefill").forEach(function (w) {
        bindWidget(w, lookup);
      });
      $all(".soge-fitment").forEach(function (w) {
        bindWidget(w, function (widget) {
          fitment(widget);
        });
      });
    });
    obs.observe(document.body, { childList: true, subtree: true });
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", boot);
  } else {
    boot();
  }
})();
