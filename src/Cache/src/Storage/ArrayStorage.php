<?php

declare(strict_types=1);

namespace Spiral\Cache\Storage;

use Psr\SimpleCache\CacheInterface;

class ArrayStorage implements CacheInterface
{
    use InteractsWithTime;

    /**
     * The array of stored values.
     */
    protected array $storage = [];

    public function __construct(
        private readonly int $ttl = 2_592_000,
    ) {}

    public function get(string $key, mixed $default = null): mixed
    {
        if (!$this->has($key)) {
            return $default;
        }

        return $this->storage[$key]['value'];
    }

    public function set(string $key, mixed $value, null|int|\DateInterval|\DateTimeInterface $ttl = null): bool
    {
        $this->storage[$key] = [
            'value' => $value,
            'timestamp' => $this->ttlToTimestamp($ttl),
        ];

        return true;
    }

    public function delete(string $key): bool
    {
        if (\array_key_exists($key, $this->storage)) {
            unset($this->storage[$key]);

            return true;
        }

        return false;
    }

    public function clear(): bool
    {
        $this->storage = [];

        return true;
    }

    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        $return = [];

        foreach ($keys as $key) {
            $return[$key] = $this->get($key, $default);
        }

        return $return;
    }

    public function setMultiple(iterable $values, null|int|\DateInterval|\DateTimeInterface $ttl = null): bool
    {
        foreach ($values as $key => $value) {
            $this->set($key, $value, $ttl);
        }

        return true;
    }

    public function deleteMultiple(iterable $keys): bool
    {
        $state = null;

        foreach ($keys as $key) {
            $result = $this->delete($key);

            $state = \is_null($state) ? $result : $result && $state;
        }

        return $state ?: false;
    }

    public function has(string $key): bool
    {
        if (!\array_key_exists($key, $this->storage)) {
            return false;
        }

        $expiresAt = $this->storage[$key]['timestamp'] ?? 0;

        if ($expiresAt !== 0 && \time() >= $expiresAt) {
            unset($this->storage[$key]);

            return false;
        }

        return true;
    }
}
