(function() {

//#region \0rolldown/runtime.js
	var __defProp = Object.defineProperty;
	var __name = (target, value) => __defProp(target, "name", {
		value,
		configurable: true
	});

//#endregion

//#region core/editor/loader/js/editor-loader.js
	var _window$pagesathiV;
	window.__pagesathiEditorV1LoadingPromise = new Promise(function(resolve) {
		window.addEventListener("pagesathi/init", function() {
			resolve();
		}, { once: true });
	});
	window.pagesathi.start();
	if (!((_window$pagesathiV = window.pagesathiV2) !== null && _window$pagesathiV !== void 0 && _window$pagesathiV.editor)) throw new Error("The PageSathi editor package was not loaded.");
	window.pagesathiV2.editor.start(document.getElementById("pagesathi-editor-wrapper-v2"));

//#endregion
})();
//# sourceMappingURL=editor-loader.js.map