(function(_wordpress_i18n) {

//#region \0rolldown/runtime.js
	var __defProp = Object.defineProperty;
	var __name = (target, value) => __defProp(target, "name", {
		value,
		configurable: true
	});

//#endregion

//#region assets/dev/js/admin/admin-feedback.js
	(function($) {
		"use strict";
		var _PageSathiAdminDialogApp = {
			cacheElements: function cacheElements() {
				this.cache = {
					$deactivateLink: $("#the-list").find("[data-slug=\"pagesathi\"] span.deactivate a"),
					$dialogHeader: $("#pagesathi-deactivate-feedback-dialog-header"),
					$dialogForm: $("#pagesathi-deactivate-feedback-dialog-form")
				};
			},
			bindEvents: function bindEvents() {
				var self = this;
				self.cache.$deactivateLink.on("click", function(event) {
					event.preventDefault();
					self.getModal().show();
				});
			},
			deactivate: function deactivate() {
				location.href = this.cache.$deactivateLink.attr("href");
			},
			initModal: function initModal() {
				var self = this;
				var modal;
				self.getModal = function() {
					if (!modal) modal = pagesathiCommon.dialogsManager.createWidget("lightbox", {
						id: "pagesathi-deactivate-feedback-modal",
						headerMessage: self.cache.$dialogHeader,
						message: self.cache.$dialogForm,
						hide: { onButtonClick: false },
						position: {
							my: "center",
							at: "center"
						},
						onReady: function onReady() {
							DialogsManager.getWidgetType("lightbox").prototype.onReady.apply(this, arguments);
							this.addButton({
								name: "submit",
								text: (0, _wordpress_i18n.__)("Send to Elementor & Deactivate", "pagesathi"),
								callback: self.sendFeedback.bind(self)
							});
							this.addButton({
								name: "skip",
								text: (0, _wordpress_i18n.__)("Skip & Deactivate", "pagesathi"),
								callback: function callback() {
									self.deactivate();
								}
							});
						},
						onShow: function onShow() {
							var $dialogModal = $("#pagesathi-deactivate-feedback-modal");
							var radioSelector = ".pagesathi-deactivate-feedback-dialog-input";
							$dialogModal.find(radioSelector).on("change", function() {
								$dialogModal.attr("data-feedback-selected", $(this).val());
							});
							$dialogModal.find(radioSelector + ":checked").trigger("change");
						}
					});
					return modal;
				};
			},
			sendFeedback: function sendFeedback() {
				var self = this;
				var formData = self.cache.$dialogForm.serialize();
				self.getModal().getElements("submit").text("").addClass("pagesathi-loading");
				$.post(ajaxurl, formData, this.deactivate.bind(this));
			},
			init: function init() {
				this.initModal();
				this.cacheElements();
				this.bindEvents();
			}
		};
		$(function() {
			_PageSathiAdminDialogApp.init();
		});
	})(jQuery);

//#endregion
})(wp.i18n);
//# sourceMappingURL=admin-feedback.js.map