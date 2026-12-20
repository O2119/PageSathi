(function(_pagesathi_editor_elements_panel_notice, react, _pagesathi_editor_current_user, _pagesathi_editor_notifications, _pagesathi_editor_ui, _pagesathi_http_client, _pagesathi_ui, _wordpress_i18n) {

//#region \0rolldown/runtime.js
	var __create = Object.create;
	var __defProp = Object.defineProperty;
	var __name = (target, value) => __defProp(target, "name", {
		value,
		configurable: true
	});
	var __getOwnPropDesc = Object.getOwnPropertyDescriptor;
	var __getOwnPropNames = Object.getOwnPropertyNames;
	var __getProtoOf = Object.getPrototypeOf;
	var __hasOwnProp = Object.prototype.hasOwnProperty;
	var __exportAll = (all, no_symbols) => {
		let target = {};
		for (var name in all) {
			__defProp(target, name, {
				get: all[name],
				enumerable: true
			});
		}
		if (!no_symbols) {
			__defProp(target, Symbol.toStringTag, { value: "Module" });
		}
		return target;
	};
	var __copyProps = (to, from, except, desc) => {
		if (from && typeof from === "object" || typeof from === "function") {
			for (var keys = __getOwnPropNames(from), i = 0, n = keys.length, key; i < n; i++) {
				key = keys[i];
				if (!__hasOwnProp.call(to, key) && key !== except) {
					__defProp(to, key, {
						get: ((k) => from[k]).bind(null, key),
						enumerable: !(desc = __getOwnPropDesc(from, key)) || desc.enumerable
					});
				}
			}
		}
		return to;
	};
	var __toESM = (mod, isNodeMode, target) => (target = mod != null ? __create(__getProtoOf(mod)) : {}, __copyProps(isNodeMode || !mod || !mod.__esModule ? __defProp(target, "default", {
		value: mod,
		enumerable: true
	}) : target, mod));

//#endregion
react = __toESM(react);

//#region packages/apps/unlock-v4-promo/src/hooks/use-promo-suppressed-message.ts
	var MESSAGE_KEY = "atomic_elements_promo";
	var usePromoSuppressedMessage = () => {
		const [suppressed, setSuppressMessage] = (0, _pagesathi_editor_current_user.useSuppressedMessage)(MESSAGE_KEY);
		return [suppressed, (0, react.useCallback)(() => {
			if (!suppressed) {
				setSuppressMessage();
				(0, _pagesathi_editor_notifications.notify)({
					type: "default",
					message: (0, _wordpress_i18n.__)("You can enable the Atomic editor anytime from Editor Settings.", "pagesathi"),
					id: MESSAGE_KEY
				});
			}
		}, [suppressed, setSuppressMessage])];
	};

//#endregion
//#region packages/apps/unlock-v4-promo/src/components/atomic-elements-promo.tsx
	var PROMO_IMAGE = (globalThis.pagesathiCommon?.config?.urls?.editorPromoImage || "data:image/svg+xml,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20width%3D%22260%22%20height%3D%22144%22%2F%3E");
	var LEARN_MORE_URL = (globalThis.pagesathiCommon?.config?.urls?.helpCenter || "");
	function AtomicElementsPromo() {
		const [suppressed, toggleSuppressMessage] = usePromoSuppressedMessage();
		const isAdmin = (0, _pagesathi_editor_current_user.getCurrentUser)()?.capabilities?.includes("manage_options");
		const activateAtomicElements = (0, react.useCallback)(async () => {
			try {
				if ((await (0, _pagesathi_http_client.httpService)().post("pagesathi/v1/operations/opt-in-v4")).data.success) window.location.reload();
			} catch {
				(0, _pagesathi_editor_notifications.notify)({
					type: "error",
					message: (0, _wordpress_i18n.__)("Failed to activate Atomic elements", "pagesathi"),
					id: "atomic-elements-promo-error"
				});
			}
		}, []);
		if (suppressed || !isAdmin) return null;
		return /* @__PURE__ */ react.createElement(_pagesathi_editor_ui.ThemeProvider, null, /* @__PURE__ */ react.createElement(_pagesathi_ui.Divider, null), /* @__PURE__ */ react.createElement(_pagesathi_ui.Box, { sx: {
			bgcolor: "background.default",
			display: "flex",
			flexDirection: "column"
		} }, /* @__PURE__ */ react.createElement(_pagesathi_ui.Box, { sx: {
			display: "flex",
			alignItems: "center",
			gap: 1,
			pl: 2.5,
			pr: 1,
			py: 1
		} }, /* @__PURE__ */ react.createElement(_pagesathi_ui.Typography, {
			variant: "subtitle2",
			sx: {
				flexGrow: 1,
				gap: 1,
				display: "flex",
				alignItems: "center"
			}
		}, (0, _wordpress_i18n.__)("Atomic Elements", "pagesathi"), /* @__PURE__ */ react.createElement(_pagesathi_ui.Chip, {
			label: (0, _wordpress_i18n.__)("New", "pagesathi"),
			size: "tiny",
			variant: "standard",
			color: "secondary"
		})), /* @__PURE__ */ react.createElement(_pagesathi_ui.CloseButton, {
			slotProps: { icon: { fontSize: "small" } },
			onClick: toggleSuppressMessage
		})), /* @__PURE__ */ react.createElement(_pagesathi_ui.Box, { sx: {
			maxHeight: 205,
			mx: 2,
			overflow: "hidden"
		} }, /* @__PURE__ */ react.createElement(_pagesathi_ui.Box, {
			component: "img",
			src: PROMO_IMAGE,
			alt: "",
			sx: {height:144,
				width: "100%",
				objectFit: "contain",
				objectPosition: "center",
				display: "block"
			}
		})), /* @__PURE__ */ react.createElement(_pagesathi_ui.Box, { sx: {
			pl: 2.5,
			pr: 4,
			pt: 2
		} }, /* @__PURE__ */ react.createElement(_pagesathi_ui.Typography, {
			variant: "caption",
			color: "text.tertiary"
		}, (0, _wordpress_i18n.__)("Build with modern, flexible elements designed for reusable styles and cleaner layouts. Your existing site and content stay exactly the same.", "pagesathi"))), /* @__PURE__ */ react.createElement(_pagesathi_ui.Box, { sx: {
			display: "flex",
			justifyContent: "flex-end",
			gap: 1,
			pb: 1.5,
			pl: 2,
			pr: 2.5,
			pt: 1
		} }, /* @__PURE__ */ react.createElement(_pagesathi_ui.Button, {
			variant: "text",
			size: "small",
			color: "secondary",
			href: LEARN_MORE_URL,
			target: "_blank"
		}, (0, _wordpress_i18n.__)("Learn more", "pagesathi")), /* @__PURE__ */ react.createElement(_pagesathi_ui.Button, {
			variant: "contained",
			size: "small",
			color: "inherit",
			sx: {
				bgcolor: "text.primary",
				color: "background.paper",
				"&:hover": {
					bgcolor: "text.secondary",
					color: "background.paper"
				}
			},
			onClick: activateAtomicElements
		}, (0, _wordpress_i18n.__)("Activate now", "pagesathi")))), /* @__PURE__ */ react.createElement(_pagesathi_ui.Divider, null));
	}

//#endregion
//#region packages/apps/unlock-v4-promo/src/init.ts
	function init() {
		const { experimentalFeatures = {} } = window.pagesathiCommon?.config || {};
		const currentAtomicElementsExperimentState = experimentalFeatures?.e_atomic_elements;
		const currentContainerExperimentState = experimentalFeatures?.container;
		if (!currentAtomicElementsExperimentState && currentContainerExperimentState) (0, _pagesathi_editor_elements_panel_notice.register)(AtomicElementsPromo);
	}

//#endregion
//#region packages/apps/unlock-v4-promo/src/index.ts
	var src_exports = /* @__PURE__ */ __exportAll({
		AtomicElementsPromo: () => AtomicElementsPromo,
		init: () => init
	});

//#endregion
//#region \0pagesathi-package-library-entry
	(window.pagesathiV2 = window.pagesathiV2 || {}).unlockV4Promo = src_exports;

//#endregion
})(pagesathiV2.editorElementsPanelNotice, React, pagesathiV2.editorCurrentUser, pagesathiV2.editorNotifications, pagesathiV2.editorUi, pagesathiV2.httpClient, pagesathiV2.ui, wp.i18n);
window.pagesathiV2.unlockV4Promo?.init?.();
//# sourceMappingURL=unlock-v4-promo.js.map