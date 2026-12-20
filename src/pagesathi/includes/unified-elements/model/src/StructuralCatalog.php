<?php
declare(strict_types=1);

namespace PageSathi\UnifiedElements\Model;

/** Verified saved-node identities. Observation never executes native queries/actions/references. */
final class StructuralCatalog
{
    public const FAMILIES = ['list','carousel','form','background-video','collection-loop','component','rich-text'];

    public static function hasFamily(string $family): bool { return in_array($family, self::FAMILIES, true); }

    public static function all(): array
    {
        $rows = [
            ['classic','icon-list','list','widget','native-icon-repeater','pagesathi/includes/widgets/icon-list.php'],
            ['classic','image-carousel','carousel','widget','native-media-gallery','pagesathi/includes/widgets/image-carousel.php'],
            ['classic','nested-carousel','carousel','widget','repeater-and-index-paired-containers','pagesathi-pro/modules/nested-carousel/widgets/nested-carousel.php'],
            ['classic','form','form','widget','native-field-and-action-settings','pagesathi-pro/modules/forms/widgets/form.php'],
            ['classic','loop-grid','collection-loop','widget','native-template-reference-and-query-settings','pagesathi-pro/modules/loop-builder/widgets/loop-grid.php'],
            ['classic','loop-carousel','collection-loop','widget','native-template-reference-and-query-settings','pagesathi-pro/modules/loop-builder/widgets/loop-carousel.php'],
            ['classic','text-editor','rich-text','widget','native-rich-html-string','pagesathi/includes/widgets/text-editor.php'],
            ['atomic','e-list','list','e-list','atomic-compound-tree','pagesathi/modules/atomic-widgets/elements/atomic-list/atomic-list/atomic-list.php'],
            ['atomic','e-carousel','carousel','e-carousel','atomic-viewport-track-slides-and-controls','pagesathi-pro/modules/atomic-carousel/elements/atomic-carousel/atomic-carousel.php'],
            ['atomic','e-form','form','e-form','atomic-fields-messages-and-action-props','pagesathi/modules/atomic-widgets/elements/atomic-form/atomic-form.php'],
            ['atomic','e-background-video','background-video','e-background-video','atomic-video-content-and-controls','pagesathi/modules/atomic-widgets/elements/atomic-background-video/atomic-background-video.php'],
            ['atomic','e-collection-loop','collection-loop','e-collection-loop','atomic-layout-item-prototypes-and-query','pagesathi-pro/modules/collection-loop/elements/collection-loop/collection-loop.php'],
            ['atomic','e-component','component','widget','native-component-reference-and-overrides','pagesathi/modules/components/widgets/component-instance.php'],
            ['atomic','e-paragraph','rich-text','widget','native-escaped-html-string','pagesathi/modules/atomic-widgets/elements/atomic-paragraph/atomic-paragraph.php'],
        ];
        $out = [];
        foreach ($rows as [$engine,$type,$family,$elType,$structure,$file]) {
            $out[$engine][$type] = [
                'family'=>$family, 'elType'=>$elType, 'widgetType'=>$elType === 'widget' ? $type : null,
                'normalization'=>'read-only-native-observation',
                'collection_read_only'=>!in_array($family,['component','rich-text'],true),
                'native_creation'=>false, 'structural_rewrite'=>false, 'cross_engine_conversion'=>false,
                'variant'=>$type, 'provider'=>null, 'source_mode'=>null,
                'structure_model'=>$structure, 'write_policy'=>'read-only-native-preservation',
                'preservation'=>'complete-native-payload-including-inactive-settings-extensions-and-children',
                'source_contract'=>['file'=>$file,'identity'=>'exact-elType-and-widgetType','resolution'=>'stored-values-only'],
            ];
        }
        return $out;
    }

    /** Additional opaque channels: paths are native and relative to this node, never flattened. */
    public static function channelPaths(string $engine, string $type): array
    {
        if (!isset(self::all()[$engine][$type])) { return []; }
        $paths = [];
        if ($engine === 'atomic') {
            $paths = ['attributes'=>['settings','attributes'],'variables'=>['variables'],'meta'=>['meta']];
            $props = [
                'e-carousel'=>['carousel.slides_per_view.native'=>'slides_per_view','carousel.slides_to_scroll.native'=>'slides_to_scroll'],
                'e-form'=>['form.actions.native'=>'actions-after-submit'],
                'e-collection-loop'=>['collection.query.native'=>'query'],
                'e-component'=>['component.reference.native'=>'component_instance'],
            ];
            foreach ($props[$type] ?? [] as $name=>$key) { $paths[$name] = ['settings',$key]; }
        } else {
            $keys = [
                'icon-list'=>['list.items.native'=>'icon_list'],
                'image-carousel'=>['carousel.media.native'=>'carousel'],
                'nested-carousel'=>['carousel.items.native'=>'carousel_items'],
                'form'=>['form.fields.native'=>'form_fields','form.actions.native'=>'submit_actions'],
                'loop-grid'=>['collection.template_reference.native'=>'template_id'],
                'loop-carousel'=>['collection.template_reference.native'=>'template_id'],
            ];
            foreach ($keys[$type] ?? [] as $name=>$key) { $paths[$name] = ['settings',$key]; }
        }
        return $paths;
    }
}
