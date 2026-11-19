/* Soge.dk Company Lookup — block editor. Vanilla JS, no build step. */
(function (blocks, element, blockEditor, components, serverSideRender, i18n) {
  "use strict";
  if (!blocks || !blocks.registerBlockType) {
    return;
  }

  var el = element.createElement;
  var InspectorControls = blockEditor.InspectorControls;
  var useBlockProps = blockEditor.useBlockProps;
  var PanelBody = components.PanelBody;
  var TextControl = components.TextControl;
  var ServerSideRender =
    serverSideRender && serverSideRender.default
      ? serverSideRender.default
      : serverSideRender;
  var __ =
    (i18n && i18n.__) ||
    function (s) {
      return s;
    };

  blocks.registerBlockType("soge-lookup/company", {
    edit: function (props) {
      var a = props.attributes;
      var blockProps = useBlockProps ? useBlockProps() : {};

      return el(
        "div",
        blockProps,
        el(
          InspectorControls,
          {},
          el(
            PanelBody,
            { title: __("Company lookup", "lynbro-soge-lookup"), initialOpen: true },
            el(TextControl, {
              label: __("Fixed company CVR (optional)", "lynbro-soge-lookup"),
              value: a.cvr,
              onChange: function (v) {
                props.setAttributes({ cvr: v });
              },
              help: __(
                "8-digit CVR number. Leave empty to show a visitor search form.",
                "soge-lookup",
              ),
            }),
          ),
        ),
        el(ServerSideRender, { block: "soge-lookup/company", attributes: a }),
      );
    },
    save: function () {
      return null;
    },
  });
})(
  window.wp.blocks,
  window.wp.element,
  window.wp.blockEditor,
  window.wp.components,
  window.wp.serverSideRender,
  window.wp.i18n,
);
