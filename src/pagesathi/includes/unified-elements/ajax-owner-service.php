<?php
declare(strict_types=1);

namespace PageSathi\UnifiedElements;

/** Advisory, request-local subtype selection. It never establishes ownership/authorization. */
final class Ajax_Owner_Service
{
    public const FILTER = 'pagesathi/document/render-element/instance';
    private $manager;
    private $lookup;

    /** Hardcoded implementation catalogue; never accept a class name from the request. */
    private const ADAPTERS = [
        'Heading_Content'=>['heading','PageSathi\\Widget_Heading','widget','heading'],
        'Button_Content'=>['button','PageSathi\\Widget_Button','widget','button'],
        'Image_Content'=>['image','PageSathi\\Widget_Image','widget','image'],
        'Container_Content'=>['container','PageSathi\\Includes\\Elements\\Container','container',null],
        'Map_Content'=>['map','PageSathi\\Widget_Google_Maps','widget','google_maps'],
    ];

    public function __construct($elementsManager, ?callable $lookup = null)
    {
        if (!is_object($elementsManager) || !method_exists($elementsManager, 'create_element_instance')) {
            throw new \InvalidArgumentException('Use the existing native elements manager.');
        }
        $this->manager = $elementsManager;
        $this->lookup = $lookup ?? static function (string $rootType): ?array {
            return class_exists(Family_Registry::class, false) ? Family_Registry::fromRoot($rootType) : null;
        };
    }

    public function register(): void
    {
        add_filter(self::FILTER, [$this, 'filter_instance'], 10, 3);
    }

    public function filter_instance($instance, $data, $context)
    {
        // Do not resurrect missing/disabled native widget types or bypass their normal creation path.
        if (!$instance instanceof \PageSathi\Element_Base || !is_callable([$instance, 'render_content'])
            || !is_array($data) || !is_array($context)
            || count($context) !== 3 || !array_key_exists('rootType', $context)
            || !array_key_exists('rootId', $context) || !array_key_exists('contentId', $context)) {
            return $instance;
        }
        foreach (['rootType','rootId','contentId'] as $key) {
            if (!is_string($context[$key]) || $context[$key] === '') { return $instance; }
        }
        if ($context['rootId'] === $context['contentId'] || ($data['id'] ?? null) !== $context['contentId']) {
            return $instance;
        }
        $spec = ($this->lookup)($context['rootType']);
        if (!is_array($spec) || ($spec['root_type'] ?? null) !== $context['rootType']
            || !is_string($spec['adapter'] ?? null) || !isset(self::ADAPTERS[$spec['adapter']])) {
            return $instance;
        }
        [$family,$nativeClass,$elType,$widgetType] = self::ADAPTERS[$spec['adapter']];
        $contentSpec = $spec['content_spec'] ?? null;
        if (($spec['family'] ?? null) !== $family || ($spec['native_class'] ?? null) !== $nativeClass
            || !is_array($contentSpec) || ($contentSpec['elType'] ?? null) !== $elType
            || !array_key_exists('widgetType', $contentSpec) || $contentSpec['widgetType'] !== $widgetType
            || ($data['elType'] ?? null) !== $elType
            || ($widgetType === null ? !empty($data['widgetType']) : ($data['widgetType'] ?? null) !== $widgetType)) {
            return $instance;
        }
        $adapterClass = __NAMESPACE__ . '\\' . $spec['adapter'];
        if (get_class($instance) === $adapterClass) { return $instance; }
        // Respect prior instance filters/custom subclasses. Adapter definitions must be explicitly loaded by parent bootstrap.
        if (get_class($instance) !== $nativeClass || !class_exists($adapterClass, false)
            || !is_subclass_of($adapterClass, $nativeClass)) {
            return $instance;
        }
        try {
            $replacement = $this->manager->create_element_instance($data, [], new $adapterClass());
        } catch (\Throwable $error) {
            return $instance;
        }
        return $replacement instanceof $adapterClass && get_class($replacement) === $adapterClass ? $replacement : $instance;
    }
}
