<?php
/**
 * Minimal Poirot Std stand-ins used when poirot/std is not installed.
 */

namespace Poirot\Std {

    if (!function_exists(__NAMESPACE__ . '\\flatten')) {
        function flatten($value)
        {
            if (is_array($value) || $value instanceof \Traversable)
                return json_encode($value);

            return (string) $value;
        }
    }

    if (!class_exists(__NAMESPACE__ . '\\ConfigurableSetter', false)) {
        class ConfigurableSetter
        {
            function __construct($options = null)
            {
                if (is_array($options) || $options instanceof \Traversable)
                    $this->setOptions($options);
            }

            function setOptions($options)
            {
                foreach ($options as $key => $val) {
                    $setter = 'set' . str_replace(' ', '', ucwords(str_replace(['_', '-'], ' ', $key)));
                    if (method_exists($this, $setter))
                        $this->{$setter}($val);
                }

                return $this;
            }
        }
    }
}

namespace Poirot\Std\Struct {

    if (!class_exists(__NAMESPACE__ . '\\DataEntity', false)) {
        class DataEntity implements \ArrayAccess, \IteratorAggregate
        {
            protected $data = [];

            function __construct($data = [])
            {
                if ($data instanceof \Traversable)
                    $data = iterator_to_array($data);

                $this->data = (array) $data;
            }

            function get($key, $default = null)
            {
                return array_key_exists($key, $this->data) ? $this->data[$key] : $default;
            }

            function toArray()
            {
                return $this->data;
            }

            function offsetExists($offset): bool
            {
                return isset($this->data[$offset]);
            }

            function offsetGet($offset): mixed
            {
                return $this->data[$offset];
            }

            function offsetSet($offset, $value): void
            {
                $this->data[$offset] = $value;
            }

            function offsetUnset($offset): void
            {
                unset($this->data[$offset]);
            }

            function getIterator(): \Traversable
            {
                return new \ArrayIterator($this->data);
            }
        }
    }
}

namespace Poirot\ApiClient\Interfaces {
    if (!interface_exists(__NAMESPACE__ . '\\iPlatform', false)) {
        interface iPlatform
        {
            function withCommand(\Poirot\ApiClient\Interfaces\Request\iApiCommand $command);
            function send();
        }
    }
}

namespace Poirot\ApiClient\Interfaces\Request {
    if (!interface_exists(__NAMESPACE__ . '\\iApiCommand', false)) {
        interface iApiCommand
        {
            function getNamespace();
            function getMethodName();
            function __toString();
        }
    }
}

namespace Poirot\ApiClient\Interfaces\Response {
    if (!interface_exists(__NAMESPACE__ . '\\iResponse', false)) {
        interface iResponse
        {
            function withMeta($data);
            function withRawBody($rawBody);
            function withResponseCode($code);
            function withException(\Exception $exception);
            function expected($callable = null);
            function getMeta($metaKey = null);
            function hasException();
            function getRawBody();
            function getResponseCode();
        }
    }
}

namespace Poirot\ApiClient\Request {
    if (!class_exists(__NAMESPACE__ . '\\Command', false)) {
        class Command implements \Poirot\ApiClient\Interfaces\Request\iApiCommand
        {
            protected $namespace = [];
            protected $methodName;
            protected $args = [];

            function __toString()
            {
                return implode('\\', $this->getNamespace()) . '::' . $this->getMethodName();
            }

            function getNamespace()
            {
                return $this->namespace;
            }

            function setMethodName($method)
            {
                $this->methodName = $method;
                return $this;
            }

            function getMethodName()
            {
                return $this->methodName;
            }

            function setArguments(array $args)
            {
                $this->args = $args;
                return $this;
            }

            function getArguments()
            {
                return $this->args;
            }
        }
    }
}

namespace Poirot\ApiClient\Exceptions {
    if (!class_exists(__NAMESPACE__ . '\\exHttpResponse', false)) {
        class exHttpResponse extends \RuntimeException {}
    }

    if (!class_exists(__NAMESPACE__ . '\\exConnection', false)) {
        class exConnection extends \RuntimeException {}
    }
}

namespace Poirot\ApiClient {
    if (!class_exists(__NAMESPACE__ . '\\ResponseOfClient', false)) {
        class ResponseOfClient implements \Poirot\ApiClient\Interfaces\Response\iResponse
        {
            protected $meta = [];
            protected $responseCode;
            protected $rawBody;
            protected $exception = null;

            function __construct($rawResponseBody, $responseCode = null, $meta = null, \Exception $exception = null)
            {
                $this->rawBody = $rawResponseBody;
                $this->responseCode = $responseCode;
                if ($meta !== null)
                    $this->meta = $meta;
                if ($exception !== null)
                    $this->exception = $exception;
            }

            function withMeta($data)
            {
                $new = clone $this;
                $new->meta = array_merge($this->meta, $data);
                return $new;
            }

            function withRawBody($rawBody)
            {
                $new = clone $this;
                $new->rawBody = $rawBody;
                return $new;
            }

            function withResponseCode($code)
            {
                $new = clone $this;
                $new->responseCode = $code;
                return $new;
            }

            function withException(\Exception $exception)
            {
                $new = clone $this;
                $new->exception = $exception;
                return $new;
            }

            function expected($callable = null)
            {
                if ($callable !== null)
                    return call_user_func($callable, $this->rawBody, $this);

                return $this->rawBody;
            }

            function getMeta($metaKey = null)
            {
                if ($metaKey !== null)
                    return isset($this->meta[$metaKey]) ? $this->meta[$metaKey] : null;

                return $this->meta;
            }

            function getRawBody()
            {
                return $this->rawBody;
            }

            function getResponseCode()
            {
                return $this->responseCode;
            }

            function hasException()
            {
                return $this->exception;
            }
        }
    }
}

namespace Poirot\ApiClient\Response {
    if (!class_exists(__NAMESPACE__ . '\\aExpectedResponse', false)) {
        abstract class aExpectedResponse
        {
            abstract function __invoke($originResult, \Poirot\ApiClient\Interfaces\Response\iResponse $self);
        }
    }

    if (!class_exists(__NAMESPACE__ . '\\ExpectedJson', false)) {
        class ExpectedJson extends aExpectedResponse
        {
            function __invoke($originResult, \Poirot\ApiClient\Interfaces\Response\iResponse $self = null)
            {
                if (false === $result = json_decode($originResult, true))
                    throw new \Exception('Server Response Cant Parse To Json.');

                return new \Poirot\Std\Struct\DataEntity($result);
            }
        }
    }
}
