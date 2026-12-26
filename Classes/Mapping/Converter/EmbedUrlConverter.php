<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Mapping\Converter;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;

/**
 * The address of the platform's player for the video, in the data of onlineMedia:
 *
 * - YouTube: https://www.youtube-nocookie.com/embed/<id>, or www.youtube.com with noCookie: false
 * - Vimeo: https://player.vimeo.com/video/<id>, with h=<hash> for unlisted videos and dnt=1
 *   unless noCookie: false
 *
 * "parameters" adds query parameters per platform, in their order, with {id} replaced by the
 * video's id. When the reference sets autoplay, autoplay=1 and the platform's parameter for
 * muting are added, since browsers start only muted videos. Other platforms give no value.
 */
final class EmbedUrlConverter extends AbstractOnlineMediaPropertyConverter
{
    private const MUTE = ['youtube' => 'mute', 'vimeo' => 'muted'];

    public function name(): string
    {
        return 'embedUrl';
    }

    protected function options(): array
    {
        return ['noCookie', 'parameters'];
    }

    protected function validateOptions(PropertyMapping $property, ConverterRegistry $converters): array
    {
        $problems = [];
        $noCookie = $property->option('noCookie');
        if ($noCookie !== null && !is_bool($noCookie)) {
            $problems[] = 'the option "noCookie" is true or false';
        }
        $parameters = $property->option('parameters');
        if ($parameters !== null && !self::validParameters($parameters)) {
            $problems[] = 'the option "parameters" maps platforms to query parameters, for example { youtube: { rel: 0 } }';
        }

        return $problems;
    }

    private static function validParameters(mixed $parameters): bool
    {
        if (!is_array($parameters) || array_is_list($parameters)) {
            return false;
        }
        foreach ($parameters as $values) {
            if (!is_array($values) || ($values !== [] && array_is_list($values))) {
                return false;
            }
            foreach ($values as $value) {
                if (!is_scalar($value)) {
                    return false;
                }
            }
        }

        return true;
    }

    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): ?string
    {
        $file = $this->file($context);
        $id = $file === null ? null : $this->mediaId($file);
        if ($file === null || $id === null || $context->image === null) {
            return null;
        }
        $platform = strtolower($file->getExtension());
        $noCookie = $property->option('noCookie') !== false;
        $query = [];
        switch ($platform) {
            case 'youtube':
                $address = sprintf('https://%s/embed/%s', $noCookie ? 'www.youtube-nocookie.com' : 'www.youtube.com', rawurlencode($id));
                break;
            case 'vimeo':
                [$id, $hash] = array_pad(explode('/', $id, 2), 2, '');
                $address = 'https://player.vimeo.com/video/' . rawurlencode($id);
                if ($hash !== '') {
                    $query['h'] = $hash;
                }
                if ($noCookie) {
                    $query['dnt'] = '1';
                }
                break;
            default:
                return null;
        }
        $parameters = $property->option('parameters');
        $own = is_array($parameters) && is_array($parameters[$platform] ?? null) ? $parameters[$platform] : [];
        foreach ($own as $name => $parameter) {
            $query[(string)$name] = str_replace('{id}', $id, self::text($parameter));
        }
        $reference = $context->image->reference;
        if ($reference->hasProperty('autoplay') && (bool)$reference->getProperty('autoplay')) {
            $query['autoplay'] = '1';
            $query[self::MUTE[$platform]] = '1';
        }

        return $query === [] ? $address : $address . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    private static function text(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? '1' : '0',
            is_scalar($value) => (string)$value,
            default => '',
        };
    }
}
