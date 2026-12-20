<?php
declare(strict_types=1);

namespace PageSathi\UnifiedElements\Model;

/** Field maps retain native scalar representations; no defaults or cross-engine conversion. */
final class RemainingFields
{
    public static function classic(array $native, string $family, string $type, callable $read): array
    {
        $collection = in_array($family, ['tabs','accordion'], true);
        $f = ['css.id'=>$read(['_element_id'],'string',!$collection), 'classes'=>$read(['_css_classes'],'string')];
        if ($f['classes']['state'] === 'literal') {
            $f['classes']['value'] = preg_split('/\s+/', trim($f['classes']['value']), -1, PREG_SPLIT_NO_EMPTY);
            $f['classes']['format'] = 'class-tokens';
        }
        if ($collection) { return $f; } // Full repeater/compound trees stay native, without item synthesis.
        if ($family === 'map') {
            $f['map.location'] = $read(['address'],'string',true);
            $f['map.zoom.native'] = $read(['zoom','size'],'native-number');
        } elseif ($family === 'divider') {
            $f['divider.style.native'] = $read(['style'],'string');
            $f['divider.content_variant'] = $read(['look'],'string');
            $look = FamilyRegistry::literalSetting($native,'look');
            if ($look === 'line_text') {
                $f['divider.text'] = $read(['text'],'string',true);
                // Native HTML_TAG accepts user-defined tags; keep tag edits on the native path.
                $f['divider.text_tag'] = $read(['html_tag'],'string');
            } elseif ($look === 'line_icon') {
                $f['divider.icon.library'] = $read(['icon','library'],'string');
                $f['divider.icon.selection'] = $read(['icon','value'],'string');
            }
            $f['divider.color.native'] = $read(['color'],'string');
            foreach (['weight','width','gap'] as $key) {
                $f['divider.' . $key . '.size'] = $read([$key,'size'],'native-number');
                $f['divider.' . $key . '.unit'] = $read([$key,'unit'],'string');
            }
        } elseif ($family === 'video') {
            $f['video.provider'] = $read(['video_type'],'string');
            $provider = FamilyRegistry::literalSetting($native,'video_type');
            if (in_array($provider,['youtube','vimeo','dailymotion'],true)) {
                $f['video.source.url'] = $read([$provider . '_url'],'string',true);
            } elseif (in_array($provider,['hosted','videopress'],true)) {
                $mode = FamilyRegistry::literalSetting($native,'insert_url');
                if ($mode === 'yes') {
                    $f['video.source.url'] = $read($provider === 'hosted' ? ['external_url','url'] : ['videopress_url'],'string',true);
                } elseif ($mode === '') {
                    $f['video.source.url'] = $read(['hosted_url','url'],'string');
                    $f['video.source.attachment_id'] = $read(['hosted_url','id'],'attachment-id');
                }
            }
            foreach (['start','end'] as $key) { $f['playback.' . $key . '.native'] = $read([$key],'native-number'); }
            foreach (['autoplay','mute','loop','controls'] as $key) { $f['playback.' . $key . '.native'] = $read([$key],'native-switcher'); }
            if ($provider === 'youtube') {
                foreach (['captions'=>'cc_load_policy','privacy'=>'yt_privacy','lazyload'=>'lazy_load','related'=>'rel'] as $key=>$source) {
                    $f['youtube.' . $key . '.native'] = $read([$source],'native-switcher');
                }
            } elseif ($provider === 'hosted') {
                $f['hosted.preload.native'] = $read(['preload'],'string');
                $f['hosted.download.native'] = $read(['download_button'],'native-switcher');
                $f['hosted.poster.url'] = $read(['poster','url'],'string');
                $f['hosted.poster.attachment_id'] = $read(['poster','id'],'attachment-id');
            }
        } elseif ($family === 'icon') {
            $f['symbol.library'] = $read(['selected_icon','library'],'string');
            $variant = FamilyRegistry::profile('classic',$type,$native)['variant'];
            if ($variant === 'svg-asset') {
                $f['symbol.asset.url'] = $read(['selected_icon','value','url'],'string');
                $f['symbol.asset.attachment_id'] = $read(['selected_icon','value','id'],'attachment-id');
            } elseif ($variant === 'font-icon') {
                $f['symbol.selection'] = $read(['selected_icon','value'],'string');
            }
            $f['icon.view.native'] = $read(['view'],'string');
            $f['icon.shape.native'] = $read(['shape'],'string');
            $f['link.url'] = $read(['link','url'],'string',true);
            $f['link.new_window'] = $read(['link','is_external'],'boolean');
        }
        return $f;
    }

    public static function atomic(array $native, string $family, string $type, callable $read): array
    {
        $collection = in_array($family,['tabs','accordion'],true);
        $f = ['css.id'=>$read([['_cssid','string']],'string',!$collection),
            'classes'=>$read([['classes','classes']],'class-list')];
        if ($collection) { return $f; }
        if ($family === 'map') {
            $f['map.location'] = $read([['location','string']],'string',true);
            $f['map.zoom.native'] = $read([['zoom','number']],'native-number');
        } elseif ($family === 'video') {
            if ($type === 'e-youtube') {
                $f['video.source.url'] = $read([['source','string']],'string',true);
                foreach (['start','end'] as $key) { $f['playback.' . $key . '.native'] = $read([[$key,'string']],'string'); }
                foreach (['autoplay','mute','loop'] as $key) { $f['playback.' . $key . '.native'] = $read([[$key,'boolean']],'boolean'); }
                $f['playback.controls.native'] = $read([['player_controls','boolean']],'boolean');
                foreach (['captions'=>'captions','privacy'=>'privacy_mode','lazyload'=>'lazyload','related'=>'rel'] as $key=>$source) {
                    $f['youtube.' . $key . '.native'] = $read([[$source,'boolean']],'boolean');
                }
            } else {
                $f['video.source.url'] = $read([['source','video-src'],['url','url']],'string');
                $f['video.source.attachment_id'] = $read([['source','video-src'],['id','video-attachment-id']],'attachment-id');
                foreach (['start'=>'start_time','end'=>'end_time'] as $key=>$source) { $f['playback.' . $key . '.native'] = $read([[$source,'number']],'native-number'); }
                foreach (['autoplay','mute','loop','controls'] as $key) { $f['playback.' . $key . '.native'] = $read([[$key,'boolean']],'boolean'); }
                $f['hosted.preload.native'] = $read([['preload','string']],'string');
                $f['hosted.download.native'] = $read([['download','boolean']],'boolean');
                $f['hosted.poster.enabled.native'] = $read([['poster_enabled','boolean']],'boolean');
                $f['hosted.poster.url'] = $read([['poster','image'],['src','image-src'],['url','url']],'string');
                $f['hosted.poster.attachment_id'] = $read([['poster','image'],['src','image-src'],['id','image-attachment-id']],'attachment-id');
            }
        } elseif ($family === 'icon') {
            // Read the discriminator itself through typed() so disabled/bound envelopes stay guarded.
            $branch = $native['settings']['svg']['$$type'] ?? null;
            if ($branch === 'icon') {
                $f['symbol.library'] = $read([['svg','icon'],['library','string']],'string');
                $f['symbol.selection'] = $read([['svg','icon'],['value','string']],'string');
            } elseif ($branch === 'svg-src') {
                $f['symbol.asset.url'] = $read([['svg','svg-src'],['url','url']],'string');
                $f['symbol.asset.attachment_id'] = $read([['svg','svg-src'],['id','image-attachment-id']],'attachment-id');
            }
            $f['link.url'] = $read([['link','link'],['destination','url']],'string',true);
            $f['link.new_window'] = $read([['link','link'],['isTargetBlank','boolean']],'boolean');
        }
        // e-divider is a plain hr with native style channels, not fabricated text/icon props.
        return $f;
    }
}
