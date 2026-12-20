<?php
declare(strict_types=1);

namespace PageSathi\UnifiedElements\Model;

/** Small literal observations only. All other structures are raw native channels. */
final class StructuralFields
{
    public static function classic(string $type, callable $read): array
    {
        $f = ['css.id'=>$read(['_element_id'],'string'), 'classes'=>$read(['_css_classes'],'string')];
        if ($type === 'text-editor') { $f['text.html'] = $read(['editor'],'string'); }
        if ($type === 'form') { $f['form.name'] = $read(['form_name'],'string'); }
        if (in_array($type,['image-carousel','nested-carousel'],true)) { $f['carousel.accessible_name'] = $read(['carousel_name'],'string'); }
        if (in_array($type,['loop-grid','loop-carousel'],true)) {
            $f['collection.template_reference.native'] = $read(['template_id'],'native-number');
        }
        return $f;
    }

    public static function atomic(string $type, callable $read): array
    {
        $f = ['css.id'=>$read([['_cssid','string']],'string'), 'classes'=>$read([['classes','classes']],'class-list')];
        $scalar = [
            'e-list'=>['list.tag.native'=>['tag','string','string'],'list.show_markers'=>['show_markers','boolean','boolean']],
            'e-carousel'=>[
                'carousel.accessible_name'=>['carousel_name','string','string'],
                'carousel.transition.native'=>['transition_type','string','string'],
                'carousel.autoplay.native'=>['autoplay','boolean','boolean'],
                'carousel.loop.native'=>['loop','boolean','boolean'],
            ],
            'e-form'=>['form.name'=>['form-name','string','string'],'form.state.native'=>['form-state','string','string']],
            'e-background-video'=>[
                'tag'=>['tag','string','string'],'playback.start.native'=>['start_time','number','native-number'],
                'playback.end.native'=>['end_time','number','native-number'],'playback.autoplay.native'=>['autoplay','boolean','boolean'],
                'playback.mute.native'=>['mute','boolean','boolean'],'playback.loop.native'=>['loop','boolean','boolean'],
                'playback.show_controls.native'=>['show_controls','boolean','boolean'],'playback.state.native'=>['state','string','string'],
            ],
            'e-collection-loop'=>[
                'collection.pagination.native'=>['pagination','boolean','boolean'],
                'collection.pagination_type.native'=>['pagination_type','string','string'],
                'collection.pagination_load_type.native'=>['pagination_load_type','string','string'],
            ],
            'e-paragraph'=>['text.html'=>['paragraph','escaped-html','string'],'tag'=>['tag','string','string']],
        ];
        foreach ($scalar[$type] ?? [] as $name=>[$key,$envelope,$format]) {
            $f[$name] = $read([[$key,$envelope]],$format);
        }
        if ($type === 'e-background-video') {
            $f['video.source.url'] = $read([['source','video-src'],['url','url']],'string');
            $f['video.source.attachment_id'] = $read([['source','video-src'],['id','video-attachment-id']],'attachment-id');
        } elseif ($type === 'e-component') {
            $f['component.reference.id.native'] = $read([['component_instance','component-instance'],['component_id','number']],'native-number');
        } elseif ($type === 'e-paragraph') {
            $f['link.url'] = $read([['link','link'],['destination','url']],'string');
        }
        return $f;
    }
}
