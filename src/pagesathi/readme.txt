=== PageSathi ===
Contributors: omprakash32254
Tags: page builder, local business, hindi, whatsapp, visual editor
Requires at least: 6.8
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 4.5.43
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Build responsive pages, import selected Elementor pages and add bilingual contact cards. Optional AI editing uses your own OpenAI key.

== Description ==

PageSathi is an independent modification of the Elementor website builder. It is maintained by AppSathi and is not affiliated with or endorsed by Elementor.

Create a service page for a local business, then add a contact card that visitors can use from their phone. Use the visual page builder for the layout or add the card directly in the WordPress block editor.

**Migration Center**

Keep Elementor active and select one or more pages to import as drafts. Compare the layouts before switching. Check unsupported widgets, forms and responsive views on staging first. Back up your site before migration.

**Optional AI editing**

An administrator can connect an OpenAI API key under Settings > PageSathi OpenAI. Describe a page or select a widget and request a change. Review the preview before applying it. See External services below for data sharing and separate usage costs.

**Local Card**

* Insert PageSathi Local Card in the WordPress block editor. Enter a business name in English, Hindi or both.
* Add your service area and working hours. The card works without a phone number.
* Add a public WhatsApp business number to show Call and WhatsApp buttons. For a ten-digit Indian mobile number starting with 6, 7, 8 or 9, PageSathi adds +91. For other numbers, start with + and the country code.
* Use the same card in the visual builder with a Shortcode widget. No API key, remote script or account is needed for the card.

Try this shortcode in a Shortcode widget. Replace both names, the area and the hours with your own details.

`[pagesathi_local_card name="Lotus Studio" hindi="कमल स्टूडियो" area="Jaipur" hours="Mon–Sat 10 am–6 pm"]`

**Page editor**

Create responsive layouts with containers, widgets and reusable templates. The Free editor works independently. PageSathi Pro is a separate optional plugin.

== Installation ==

1. Back up your site. If you already use another page builder, try PageSathi on a staging site first.
2. In your WordPress dashboard, open Plugins, choose Add New Plugin and search for PageSathi. Select Install Now, then Activate.
3. Open a page and choose one of the two editing methods below.
4. Preview your page on desktop and mobile. Check the name, hours and contact links before you publish.

**WordPress block editor**

Open the block inserter and search for PageSathi Local Card. Select the block, open its settings and enter the business name in English, Hindi or both. Add the area, hours and a public number if you want contact buttons.

**PageSathi visual editor**

Select Edit with PageSathi. Search for the Shortcode widget, drag it onto the page and paste the example from the description. Change the sample details. Add a phone attribute with your public number in international format to display the Call and WhatsApp buttons.

== Frequently Asked Questions ==

= Can I use the visual editor without Pro? =

Yes. Install and activate PageSathi to start building pages. Pro is an optional separate plugin.

= Can I use the card on a page built with the WordPress block editor? =

Yes. Insert the PageSathi Local Card block. You can keep editing that page in the block editor.

= Why are the contact buttons missing? =

Enter a name in at least one language and add a number in the Public phone and WhatsApp number field. For international numbers, include the plus sign and country code. The complete number must contain 8 to 15 digits. Leaving the number blank hides both buttons.

= Does this migrate pages from another builder? =

Use PageSathi > Migration Center > Import selected pages for Elementor pages. Full-site migration and template imports require the separate Pro extension. Check Backups & restore before making further edits, as later changes can prevent restoration.

= Can I show only Hindi or only English? =

Yes. Fill in either business name or use both. The two name fields let you write the wording yourself.

= Does the card need a WhatsApp API key? =

No. The link opens WhatsApp when a visitor chooses it. Leave the phone field blank to hide both contact buttons.

== Screenshots ==

1. The PageSathi getting-started screen with bilingual instructions.
2. A Local Card on a WordPress page with opening hours and contact links.
3. The same page in a narrow mobile layout.

== External services ==

Optional PageSathi Cloud Library contacts appsathi.com only when you choose Browse cloud designs, refresh, preview or import. Catalog requests include the requesting IP address. Design requests include a design ID. For Pro designs the server also sends your existing PageSathi license key, installation ID and site URL to AppSathi to check access. My Templates remains local. Previews open on appsathi.com. Kit imports create unpublished pages and do not change your homepage. Review sample links and content before publishing. [AppSathi privacy](https://appsathi.com/privacy-policy/) and [terms](https://appsathi.com/terms/).

The editor includes optional integrations for browser model context and the Angie SDK. The editor entry point does not start these adapters automatically. Other installed code can explicitly start them. Review that integration before enabling it.

PageSathi AI is optional. Only administrators with permission to edit the document can request a preview. The plugin sends the API key to OpenAI as a bearer credential. It does not include the key in the prompt. A saved key is encrypted using a key derived from the WordPress authentication salt. Rotating that salt can require entering the API key again.

When you request a preview, PageSathi sends the prompt, model, instructions and relevant context such as document and region types, supported widget roles and widget counts to OpenAI. Text requests use the Responses API with storage disabled for the response. This setting does not describe all provider retention policies. Edit also sends the selected text. The assistant requires a configured API key. Older API clients may still request images or submit drafts for refinement. Three-page previews are stored temporarily on your server for up to 15 minutes. Creating drafts requires a separate click. Testing a configured key contacts the model endpoint. An OpenAI account and usage charges may apply. Avoid putting sensitive content in prompts.
[OpenAI terms](https://openai.com/policies/services-agreement/) and [privacy](https://openai.com/policies/privacy-policy/).

The Local Card generates ordinary links. Visitors who choose WhatsApp open wa.me with the public number and any suggested message. The visitor decides whether to send it. Avoid private data in the message.
[WhatsApp terms](https://www.whatsapp.com/legal/terms-of-service) and [privacy](https://www.whatsapp.com/legal/privacy-policy).

Optional Google Fonts can request styles and font files from Google, including the visitor IP address. [Google terms](https://policies.google.com/terms) and [privacy](https://policies.google.com/privacy).

Optional account connections and remote templates can communicate with Elementor services using the site address, connection identifiers and requested resource. If an administrator submits the beta signup, the submitted email address, site language and plugin version are sent to Elementor. If you choose to submit the deactivation form, Elementor receives the selected reason, any feedback text, the site language and the plugin version. Avoid including private information. [Elementor terms](https://elementor.com/terms/) and [privacy](https://elementor.com/about/privacy/).

== Source ==

AppSathi maintains the [PageSathi source code and build tools](https://github.com/O2119/PageSathi). The [build instructions](https://github.com/O2119/PageSathi/blob/main/README.md#build-from-an-empty-output-directory) list the required versions, input archives and commands for creating the plugin ZIP.

The editor is based on [Elementor 4.4.1](https://github.com/elementor/elementor/tree/f1bfaf709b520f8306393b49e38c262843012e81). This upstream reference covers the original project. PageSathi includes separate changes by AppSathi.

== Software freedoms ==

AppSathi last modified this distribution on 26 December 2026. The original Elementor software is by Elementor and its contributors.

You may use, study, modify and redistribute the GPL-covered code under the GNU General Public License, version 3 or any later version. This includes sharing and selling copies under the GPL. Keep the applicable notices, mark changes and their dates, and provide the corresponding source as required by the GPL.

Your subscription status does not limit these GPL permissions. Access to hosted services, update delivery and support may require a separate account or subscription. Do not include account credentials, private keys or subscription tokens when sharing code. Third-party components retain their own licenses.

See license.txt for the full GPL and third-party-notices.txt for additional notices.

== Credits ==

Editor icons are adapted from [Lucide](https://lucide.dev/) 1.94.0. The bundled license includes ISC and MIT notices.

Derived from the open-source Elementor project by Elementor and contributors. Original code and bundled libraries retain their respective copyright and licensing notices. AppSathi maintains the modifications, including the Local Card. See license.txt and third-party-notices.txt.

== Changelog ==

= 4.5.43 =
* Edit supported HTML elements in the sidebar and access element actions from the canvas.
* Improve code preview, responsive styles, draft recovery and native widget placement.
* Choose the page layout in Code. Blank page drafts start with Canvas on first code entry.

= 4.5.42 =
* Improve Settings notice contrast and position WordPress notices below the header.

= 4.5.41 =
* Manage Canvas CSS, static scripts, font weights and layout caching in Settings > Performance. Create responsive WebP copies from the Media Library.

= 4.5.40 =
* Smaller styles for simple Canvas pages, conditional frontend scripts and on-demand cloud navigation and motion styles. Includes editable floating buttons and native header controls.

= 4.5.39 =
* Open the first available Content section when adding an element, including after working in Style or Advanced.

= 4.5.38 =
* Add editable dropdown links to headings, with keyboard navigation and responsive submenus.

= 4.5.37 =
* Responsive cloud headers with compact navigation, keyboard controls and touch-friendly actions. Reinsert your selected header to apply the new layout.

= 4.5.36 =
* Preview cloud headers and footers for free. Use PageSathi Pro to import and edit Theme Builder headers and footers. Other free layouts remain available.

= 4.5.35 =
* Import visual cloud templates with nested containers, editable headings, text, buttons, dividers and spacers. Validate portable controls and rebuild widget IDs on import.

= 4.5.34 =
* Browse cloud designs, website kits, site templates and personal favorites in one editor library. Preview layouts and filter by category or plan.

= 4.5.33 =
* Remove Header AI and header prompts. Preserve existing header styles and manual editing.

= 4.5.32 =
* Add an optional Cloud Library with editable templates and draft website kits.
* Improve template permissions, exports and Elementor compatibility.

= 4.5.31 =
* Keep AI header logos and mobile menus aligned and adapt shopping controls to screen width.

= 4.5.30 =
* Add AppSathi, Minimal and Shop prompt suggestions for new header templates with responsive navigation.

= 4.5.29 =
* Add signed updates, release details and previous-version restore for the AppSathi distribution.

= 4.5.28 =
* Create editable header, footer, post, archive, popup and store layouts from the current template in the AI editor.

= 4.5.27 =
* Build editable WooCommerce Single Product templates and choose native lists or dividers in AI layouts.

= 4.5.26 =
* Detect template roles and named regions in the editor and limit changes to the requested area.

= 4.5.25 =
* Remove local fallback generation. The editor assistant requires OpenAI setup.

= 4.5.24 =
* Use one compact prompt field with Enter for preview and Shift+Enter for a new line.

= 4.5.23 =
* Add a selection-aware editor sidebar with quick actions, previews and history controls.

= 4.5.22 =
* Simplify PageSathi AI to Create page, Redesign and Edit. Preview changes before applying them.

= 4.5.21 =
* Remove the Design dropdown and let AI Studio select a palette, heading style, card layout and spacing from the brief.

= 4.5.20 =
* Add AI Studio for editable pages, three-page draft sites, rewriting, SEO, CSS and downloadable images. Review and refine drafts before use.

= 4.5.19 =
* Add Undo and Redo buttons to the editor toolbar with automatic history availability.

= 4.5.18 =
* Remove the Angie button and promotional popover from the PageSathi editor toolbar.

= 4.5.17 =
* Go from Choose pages directly to Confirm switch while keeping compatibility checks, backups and restore.

= 4.5.16 =
* Connect multiple MCP clients with individual tokens, setup guides, connection tests and activity history. Draft creation requires separate permission.

= 4.5.15 =
* Add optional read-only MCP access under System. Connect with a revocable token over HTTPS to list public pages and posts. Disabled by default.

= 4.5.14 =
* Redesigned the editor sidebar with clearer active links, keyboard focus and a full menu on phones.

= 4.5.13 =
* Use the same PageSathi header across WordPress admin screens. Remove duplicate navigation on Submissions and support direct links to menu groups.

= 4.5.12 =
* Show one header and sidebar on Floating Elements while keeping PageSathi and Elementor navigation separate.

= 4.5.11 =
* Find PageSathi help and release notes in the editor header. The mobile header now keeps the PageSathi name visible.

= 4.5.10 =
* Restore Editor and Quick Start with server-rendered shortcuts, recent pages and PageSathi branding.

= 4.5.9 =
* Search across settings, see unsaved changes, validate selection lists and confirm saves. Fix editor links and form navigation.

= 4.5.8 =
* Open PageSathi settings directly from Plugins and isolate sidebar selection when Elementor is active.

= 4.5.7 =
* Compare plans on the dashboard and find PageSathi Pro from the menu, plugins list, editor and Migration Center.

= 4.5.6 =
* Find migrations, page activity, backups and the step-by-step guide in a single Migration Center.

= 4.5.5 =
* Share page previews, revision checks and rollback protection with the Pro website migration workflow.

= 4.5.4 =
* Preview the original Elementor design, save PageSathi edits before restore and return from per-page backup history.

= 4.5.3 =
* Choose Elementor pages, compare designs side by side and confirm only reviewed pages. Find migrated pages and restore actions separately.

= 4.5.2 =
* Add Migration Manager with batch compatibility reports, reviewed previews, background switching, protected restore and page history.

= 4.5.1 =
* Refresh the dashboard, show recent pages and preserve Elementor activation, editor links and previews.

= 4.5.0 =
* Separate Elementor pages on new installations. Check widgets and preview a private draft before switching a page. Keep Elementor installed for rollback.

= 4.4.4 =
* Use local Lucide icons for the legacy editor icon classes and inline graphics.
* Defer the editor MCP readiness signal until an integration explicitly starts the adapter.
* Limit diagnostic output and keep exception details out of component responses and import summaries.
* Remove the inherited Pro installer and related setup screens from the directory edition.
* Isolate connection attempts by session and expire unused authorization links after ten minutes.
* Added the bilingual Local Card block and shortcode.
* Added a local getting-started screen.
* Improved the narrow-screen toolbar and panel, and removed the automatic Angie promotion in widget creation.
* Use public React root APIs for the editor and related tools.
* Automatic MCP adapter startup is disabled in the editor entry point.
* Improved document access checks, background queue handling and multisite isolation.
* Bundled Ace 1.43.2 locally. See assets/lib/ace/LICENSE.txt for its license.
* Removed the AppSathi updater and automatic product news requests from the directory edition.
* Changed remote font defaults for new installations.
* Disabled the inherited usage-reporting service and editor analytics proxy in this edition.
* Improved permissions for floating elements, AI preference checks and React ref handling.
