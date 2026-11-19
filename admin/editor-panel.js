/* Soge.dk — editor sidebar panel.
 * Type a plate or CVR once; the looked-up fields are written into this entry's
 * custom fields, ready to be shown with core blocks via Block Bindings.
 * Vanilla JS, no build step.
 */
(function (wp) {
  "use strict";
  if (!wp || !wp.plugins || !wp.element || !wp.data) {
    return;
  }

  var el = wp.element.createElement;
  var useState = wp.element.useState;
  var __ = (wp.i18n && wp.i18n.__) || function (s) { return s; };
  var C = wp.components;
  var cfg = window.sogeLookupEditor || { fields: {}, prefix: "lynbro_" };

  // PluginDocumentSettingPanel moved from wp.editPost to wp.editor in WP 6.6.
  var Panel =
    (wp.editor && wp.editor.PluginDocumentSettingPanel) ||
    (wp.editPost && wp.editPost.PluginDocumentSettingPanel);
  if (!Panel) {
    return;
  }

  function apiFetch(path) {
    var af =
      typeof wp.apiFetch === "function"
        ? wp.apiFetch
        : wp.apiFetch && wp.apiFetch.default;
    return af({ path: path });
  }

  function Lookup(props) {
    var type = props.type;
    var labels = cfg.fields[type] || {};
    var state = useState("");
    var query = state[0];
    var setQuery = state[1];
    var st2 = useState(null);
    var status = st2[0];
    var setStatus = st2[1];
    var st3 = useState(false);
    var busy = st3[0];
    var setBusy = st3[1];

    var meta = wp.data.useSelect(function (select) {
      var ed = select("core/editor");
      return (ed && ed.getEditedPostAttribute("meta")) || {};
    }, []);
    var editPost = wp.data.useDispatch("core/editor").editPost;

    function run() {
      var q = (query || "").trim();
      if (!q) {
        setStatus({ tone: "error", text: __("Enter a value first.", "lynbro-soge-lookup") });
        return;
      }
      setBusy(true);
      setStatus({ tone: "info", text: __("Searching…", "lynbro-soge-lookup") });
      apiFetch(
        "/soge-lookup/v1/data?type=" +
          encodeURIComponent(type) +
          "&q=" +
          encodeURIComponent(q),
      )
        .then(function (res) {
          setBusy(false);
          if (!res || !res.ok || !res.data) {
            setStatus({
              tone: "error",
              text: (res && res.message) || __("Lookup failed.", "lynbro-soge-lookup"),
            });
            return;
          }
          var next = {};
          var filled = 0;
          Object.keys(labels).forEach(function (field) {
            var v = res.data[field];
            if (v === undefined || v === null || v === "" || typeof v === "object") {
              return;
            }
            next[cfg.prefix + type + "_" + field] =
              typeof v === "boolean" ? (v ? "1" : "") : String(v);
            filled++;
          });
          if (!filled) {
            setStatus({ tone: "error", text: __("Nothing to store.", "lynbro-soge-lookup") });
            return;
          }
          editPost({ meta: next });
          setStatus({
            tone: "success",
            /* translators: %d: number of custom fields filled. */
            text: __("Filled %d fields — remember to save.", "lynbro-soge-lookup").replace(
              "%d",
              filled,
            ),
          });
        })
        .catch(function () {
          setBusy(false);
          setStatus({ tone: "error", text: __("Lookup failed.", "lynbro-soge-lookup") });
        });
    }

    function clear() {
      var next = {};
      Object.keys(labels).forEach(function (field) {
        next[cfg.prefix + type + "_" + field] = "";
      });
      editPost({ meta: next });
      setStatus({ tone: "info", text: __("Cleared.", "lynbro-soge-lookup") });
    }

    // Show what is currently stored, so the panel reflects the entry.
    var stored = [];
    Object.keys(labels).forEach(function (field) {
      var v = meta[cfg.prefix + type + "_" + field];
      if (v) {
        stored.push(el("li", { key: field }, labels[field] + ": " + v));
      }
    });

    return el(
      "div",
      { style: { marginBottom: "16px" } },
      el(C.TextControl, {
        label:
          "vehicle" === type
            ? __("Registration number or VIN", "lynbro-soge-lookup")
            : __("CVR number or company name", "lynbro-soge-lookup"),
        value: query,
        onChange: setQuery,
        onKeyDown: function (e) {
          if (e.key === "Enter") {
            e.preventDefault();
            run();
          }
        },
      }),
      el(
        "div",
        { style: { display: "flex", gap: "8px", marginBottom: "8px" } },
        el(
          C.Button,
          { variant: "primary", onClick: run, isBusy: busy, disabled: busy },
          "vehicle" === type
            ? __("Fetch vehicle", "lynbro-soge-lookup")
            : __("Fetch company", "lynbro-soge-lookup"),
        ),
        stored.length
          ? el(C.Button, { variant: "tertiary", onClick: clear }, __("Clear", "lynbro-soge-lookup"))
          : null,
      ),
      status
        ? el(
            "p",
            {
              style: {
                margin: "0 0 8px",
                color:
                  status.tone === "error"
                    ? "#b32d2e"
                    : status.tone === "success"
                      ? "#1a6b4a"
                      : "#5b6b63",
              },
            },
            status.text,
          )
        : null,
      stored.length
        ? el(
            "ul",
            { style: { margin: 0, paddingLeft: "18px", fontSize: "12px", color: "#5b6b63" } },
            stored,
          )
        : el(
            "p",
            { style: { margin: 0, fontSize: "12px", color: "#5b6b63" } },
            __(
              "Nothing stored yet. After fetching, show any field with a block — bind it to this entry’s custom fields.",
              "soge-lookup",
            ),
          ),
    );
  }

  wp.plugins.registerPlugin("soge-lookup-panel", {
    render: function () {
      return el(
        Panel,
        {
          name: "soge-lookup-panel",
          title: __("Soge.dk data", "lynbro-soge-lookup"),
          className: "soge-lookup-panel",
        },
        el(Lookup, { type: "vehicle" }),
        el(Lookup, { type: "company" }),
      );
    },
  });
})(window.wp);
