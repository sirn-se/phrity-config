<?php

namespace Phrity\Config;

use Phrity\Util\AccessorTrait;
use Phrity\Util\Transformer\Type;
use Phrity\Util\Transformer\TransformerInterface;

class Configuration implements ConfigurationInterface
{
    use AccessorTrait;

    protected object $config;


    /* ---------- Public methods ----------------------------------------------------------------------------------- */

    /**
     * Create new Configuration insatnce.
     * @param object|array<mixed> $config Source config data
     */
    public function __construct(object|array $config = [])
    {
        $this->config = (object)$this->normalize($config);
    }

    /**
     * Get config value, optionally with default.
     * @param string $id Config identifier, support path resolve i.e. "my/conf/value"
     * @param mixed ...$opt Options
     *   - default Return default value if path not set
     *   - coerce Cast type
     * @return mixed Requested config value
     * @throws NotFoundException If requested config not set and no default specified
     * @throws CoercionException If config could not be coerced
     */
    public function get(string $id, mixed ...$opt): mixed
    {
        if (!$this->has($id) && !array_key_exists('default', $opt)) {
            throw new NotFoundException("No configuration entry with id '{$id}'.");
        }
        $opt = array_merge(['default' => null, 'coerce' => null], $opt);
        $path = $this->accessorParsePath(strtolower($id), '/');
        // @deprecated Remove this backward comability fix
        $opt['coerce'] = $opt['coerce'] == 'null' ? 'NULL' : $opt['coerce'];
        return $this->accessorGet($this->config, $path, $opt['default'], $opt['coerce']);
    }

    /**
     * If config value is exists.
     * @param string $id Config identifier, support path resolve i.e. "my/conf/value"
     * @return bool True if config exist
     */
    public function has(string $id): bool
    {
        $path = $this->accessorParsePath(strtolower($id), '/');
        return $this->accessorHas($this->config, $path);
    }

    /**
     * Merge this with another Configuration instance and return.
     * @param ConfigurationInterface $config The Configuration instance to merge
     * @return self New Configuration instance with merged result
     */
    public function merge(ConfigurationInterface $config): self
    {
        return new self($this->merger($this->config, $config->jsonSerialize()));
    }

    /**
     * Return as anonymous onject.
     * @return object
     */
    public function jsonSerialize(): object
    {
        return $this->config;
    }


    /* ---------- Private helper methods --------------------------------------------------------------------------- */

    protected function normalize(mixed $data): mixed
    {
        if (is_scalar($data) || is_null($data)) {
            return $data;
        }
        if (is_array($data) && array_is_list($data)) {
            return array_map(function (mixed $value): mixed {
                return $this->normalize($value);
            }, $data);
        }
        $data = $this->transform($data, Type::ARRAY);
        $changed = (object)[];
        array_walk($data, function (mixed $value, string $key) use ($changed) {
            $key = strtolower($key);
            $changed->$key = $this->normalize($value);
        });
        return (object)$changed;
    }

    protected function merger(object $d1, object $d2): object
    {
        $d2 = $this->transform($d2, Type::ARRAY);
        $changed = clone $d1;
        array_walk($d2, function (mixed $value, string $key) use ($changed) {
            if (!property_exists($changed, $key) || gettype($value) != gettype($changed->$key) || is_scalar($value)) {
                $changed->$key = $value;
            } elseif (is_array($value) && is_array($changed->$key)) {
                $changed->$key = array_values(array_merge($changed->$key, $value));
            } elseif (is_object($value) && is_object($changed->$key)) {
                $changed->$key = $this->merger($changed->$key, $value);
            }
        });
        return $changed;
    }

    protected function transform(mixed $subject, string|null $type = null): mixed
    {
        if ($this->accessorTransformer === null) {
            $this->accessorTransformer = new CoercionTransformer();
        }
        return $this->accessorTransformer->transform($subject, $type);
    }
}
