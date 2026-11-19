/* Soge.dk Form Prefill — block editor. Vanilla JS, no build step. */
(function (blocks, element, blockEditor, components, i18n) {
	"use strict";
	if (!blocks || !blocks.registerBlockType) {
		return;
	}

	var el = element.createElement;
	var InspectorControls = blockEditor.InspectorControls;
	var useBlockProps = blockEditor.useBlockProps;
	var PanelBody = components.PanelBody;
	var TextControl = components.TextControl;
	var SelectControl = components.SelectControl;
	var ToggleControl = components.ToggleControl;
	var __ = (i18n && i18n.__) || function (s) { return s; };

	var CFG = window.sogePrefillEditor || { roles: { vehicle: {}, company: {} }, presets: {} };

	function mapControls(props, type, attrKey) {
		var roles = CFG.roles[type] || {};
		var map = props.attributes[attrKey] || {};
		return Object.keys(roles).map(function (role) {
			return el(TextControl, {
				key: role,
				label: roles[role],
				value: map[role] || "",
				placeholder: __("CSS selector, e.g. #billing_company", "lynbro-soge-lookup"),
				onChange: function (v) {
					var next = Object.assign({}, props.attributes[attrKey] || {});
					if (v) {
						next[role] = v;
					} else {
						delete next[role];
					}
					var patch = {};
					patch[attrKey] = next;
					props.setAttributes(patch);
				},
			});
		});
	}

	function presetOptions() {
		var opts = [{ label: __("— Apply a preset —", "lynbro-soge-lookup"), value: "" }];
		Object.keys(CFG.presets).forEach(function (k) {
			opts.push({ label: CFG.presets[k].label, value: k });
		});
		return opts;
	}

	function applyPreset(props, key) {
		var p = CFG.presets[key];
		if (!p) {
			return;
		}
		var patch = {};
		if (p.vehicle) {
			patch.vehicleMap = Object.assign({}, props.attributes.vehicleMap || {}, p.vehicle);
		}
		if (p.company) {
			patch.companyMap = Object.assign({}, props.attributes.companyMap || {}, p.company);
		}
		props.setAttributes(patch);
	}

	blocks.registerBlockType("soge-lookup/prefill", {
		edit: function (props) {
			var a = props.attributes;
			var blockProps = useBlockProps ? useBlockProps() : {};
			var showVehicle = a.fields !== "company";
			var showCompany = a.fields !== "vehicle";

			var panels = [
				el(
					PanelBody,
					{ title: __("Prefill setup", "lynbro-soge-lookup"), initialOpen: true },
					el(SelectControl, {
						label: __("Lookups", "lynbro-soge-lookup"),
						value: a.fields,
						options: [
							{ label: __("Vehicle + Company", "lynbro-soge-lookup"), value: "both" },
							{ label: __("Vehicle only", "lynbro-soge-lookup"), value: "vehicle" },
							{ label: __("Company only", "lynbro-soge-lookup"), value: "company" },
						],
						onChange: function (v) { props.setAttributes({ fields: v }); },
					}),
					el(ToggleControl, {
						label: __("Auto-fill matching fields", "lynbro-soge-lookup"),
						checked: a.auto !== false,
						onChange: function (v) { props.setAttributes({ auto: v }); },
						help: __("Detects common form fields (WooCommerce billing, address fields) automatically. Turn off to fill only the selectors you set below.", "lynbro-soge-lookup"),
					}),
					el(SelectControl, {
						label: __("Field-mapping preset", "lynbro-soge-lookup"),
						value: "",
						options: presetOptions(),
						onChange: function (v) { applyPreset(props, v); },
						help: __("Fills selectors for a known form; you can edit them below.", "lynbro-soge-lookup"),
					})
				),
			];
			if (showCompany) {
				panels.push(
					el(
						PanelBody,
						{ title: __("Company fields → selectors", "lynbro-soge-lookup"), initialOpen: false },
						mapControls(props, "company", "companyMap")
					)
				);
			}
			if (showVehicle) {
				panels.push(
					el(
						PanelBody,
						{ title: __("Vehicle fields → selectors", "lynbro-soge-lookup"), initialOpen: false },
						mapControls(props, "vehicle", "vehicleMap")
					)
				);
			}

			return el(
				"div",
				blockProps,
				el.apply(null, [InspectorControls, {}].concat(panels)),
				el(
					"div",
					{ className: "soge-prefill-editor-hint", style: { border: "1px dashed #cbd5e1", borderRadius: "10px", padding: "16px" } },
					el("strong", {}, "🚗🏢 " + __("Soge.dk Form Prefill", "lynbro-soge-lookup")),
					el("p", { style: { margin: "6px 0 0", color: "#5b6b63" } },
						__("Shows a plate/CVR lookup that fills the mapped fields on the front end. Set the target fields in the block sidebar.", "lynbro-soge-lookup"))
				)
			);
		},
		save: function () { return null; },
	});
})(
	window.wp.blocks,
	window.wp.element,
	window.wp.blockEditor,
	window.wp.components,
	window.wp.i18n
);
