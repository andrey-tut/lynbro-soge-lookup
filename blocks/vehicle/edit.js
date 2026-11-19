/* Soge.dk Vehicle Lookup — block editor. Vanilla JS, no build step. */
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

  blocks.registerBlockType("soge-lookup/vehicle", {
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
            { title: __("Vehicle lookup", "lynbro-soge-lookup"), initialOpen: true },
            el(TextControl, {
              label: __("Fixed vehicle (optional)", "lynbro-soge-lookup"),
              value: a.identifier,
              onChange: function (v) {
                props.setAttributes({ identifier: v });
              },
              help: __(
                "Registration number or VIN. Leave empty to show a visitor search form.",
                "soge-lookup",
              ),
            }),
          ),
        ),
        el(ServerSideRender, { block: "soge-lookup/vehicle", attributes: a }),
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
