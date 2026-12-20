# Unified PageSathi elements

New primary elements use a typed root and one real native compatibility content
child. The root owns reusable classes, responsive/state styles, attributes and
interactions. The content child owns its existing content, provider controls,
native style/advanced settings and frontend handlers. Container keeps its native
layout children inside that compatibility slot.

`Family_Registry` declares root identity, exact native content identity and picker
metadata. Native creation allocates IDs. Existing Classic/Atomic registrations
remain intact; picker visibility does not convert saved documents.

## Style targets

The `classes` prop styles the root element box. The `content-classes` prop applies
resolved native class names to the following content surfaces:

| Family | Native content surface |
| --- | --- |
| Heading | Owning heading title |
| Button | Native anchor or non-submit button |
| Image | Image, with an independent `caption-classes` target for its caption |
| Container | Direct boxed inner layout surface, otherwise the owning container |
| Map | Owning map iframe |
| Divider | Separator span; native controls retain line/text/icon/pattern behavior |
| Icon | Linked or unlinked icon surface, preserving its SVG/font contents |
| Video | Player frame, preserving its media, overlay and lightbox contracts |

The Video frame target is separate from a direct video/iframe source element.
Specialized native media variants remain available for their distinct contracts.

`StyleTargets` decorates compiled native HTML with WordPress's HTML tag processor.
It accepts class names from the native resolver and fails closed for ambiguous or
unbalanced fragments. The editor applies the same owning-target policy after
native content replacement and removes only classes that it applied itself.
Empty Icon/Video editor roots keep a selectable placeholder; public markup does
not acquire a placeholder or minimum height.

## Compatibility data

`model/` provides explicit Classic/Atomic projections with native field provenance
and exact raw restoration. Foundation/content writes are bounded to their
advertised existing literal fields. Structural families retain their native
children, actions, query/component references and engine-specific settings. A
read-only adapter is a preservation contract, not a cross-engine conversion or
an assertion of runtime feature parity.

Old schema projections must retain their version and regenerate exactly when
read from their saved envelope. New family contracts use an explicit schema
version; unknown or dynamic/global data stays in the native payload.

## Picker

The category projection uses capability names and places primary Elements first.
Category IDs, third-party metadata and availability/promotion data remain native.
Distinct text, semantic rule, SVG, media, form and composable structural variants
retain descriptive names and required child registrations.

## Advanced family choices

The editor consolidates equivalent native cards into Tabs, Accordion, Carousel,
Form, Collection, List and Text entries. Multiple modes open a compact choice
list built from the original native item views. Single available modes insert
directly. Duplicate cards for the exact same native identity are deduplicated;
custom presets and integration cards are excluded from that pass.

This is an editor presentation layer. It does not register a family element,
rewrite saved nodes, add a frontend wrapper, or merge incompatible structures.
Required native children, handlers, style compilation, queries, form actions,
bindings and capability/license checks remain native. Availability and promotion
metadata travel with the original item; a locked choice remains locked.

Family metadata uses a WeakMap outside model attributes. Search matches native
aliases; a saved Favorite mode is preferred without changing stored favorites.
The chooser uses no polling and its small module loads only in the editor.

## Compact plain Heading output

Public plain-text Headings without root styles/attributes/interactions or native
wrapper-affecting settings omit the compatibility div. Native rendering/hooks,
saved nodes, class registration and the full editor/iframe DOM are retained.
The native Heading CSS ancestor marker moves to the surviving root. Empty style
target metadata and unused interaction identity are omitted only on this path.
Styled, dynamic, rich-text, custom, non-default-size and hook-decorated Headings
retain their existing markup. No saved content or IDs are migrated.
