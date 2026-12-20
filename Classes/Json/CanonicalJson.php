<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Json;

/**
 * Encodes data as JSON in a canonical form: object keys sorted recursively,
 * lists kept in their order. Equal data gives equal bytes regardless of the
 * order in which object keys were added.
 *
 * Arrays with consecutive keys from 0 (array_is_list()) are lists, all other
 * arrays and all objects are JSON objects. An empty array is an empty list;
 * use an empty stdClass for an empty object.
 */
final class CanonicalJson
{
    private const FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR;

    /**
     * @throws \JsonException
     */
    public function encode(mixed $data): string
    {
        return json_encode($this->normalize($data), self::FLAGS);
    }

    /**
     * SHA-256 of the canonical encoding, as 64 hexadecimal characters.
     *
     * @throws \JsonException
     */
    public function checksum(mixed $data): string
    {
        return hash('sha256', $this->encode($data));
    }

    private function normalize(mixed $data): mixed
    {
        if ($data instanceof \JsonSerializable) {
            return $this->normalize($data->jsonSerialize());
        }
        if (is_object($data)) {
            return $this->object(get_object_vars($data));
        }
        if (is_array($data)) {
            return array_is_list($data)
                ? array_map($this->normalize(...), $data)
                : $this->object($data);
        }

        return $data;
    }

    /**
     * @param array<array-key, mixed> $properties
     */
    private function object(array $properties): \stdClass
    {
        $normalized = [];
        foreach ($properties as $key => $value) {
            $normalized[(string)$key] = $this->normalize($value);
        }
        uksort($normalized, static fn(string|int $a, string|int $b): int => strcmp((string)$a, (string)$b));

        $object = new \stdClass();
        foreach ($normalized as $key => $value) {
            $object->{(string)$key} = $value;
        }

        return $object;
    }
}
