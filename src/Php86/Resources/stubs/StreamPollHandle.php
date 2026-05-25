<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

if (\PHP_VERSION_ID < 80600 && \PHP_VERSION_ID >= 80100) {
    final class StreamPollHandle implements Io\Poll\Handle
    {
        private $stream;

        public function __construct($stream)
        {
            if (is_resource($stream)) {
                $type = get_resource_type($stream);
                if ('stream' !== $type && 'persistent stream' !== $type) {
                    throw new TypeError(sprintf('%s(): Argument #1 ($stream) must be of type stream resource, resource (%s) given', __METHOD__, $type));
                }
            } elseif ('resource (closed)' !== gettype($stream)) {
                throw new TypeError(sprintf('%s(): Argument #1 ($stream) must be of type stream resource, %s given', __METHOD__, get_debug_type($stream)));
            }

            $this->stream = $stream;
        }

        public function getStream()
        {
            return $this->stream;
        }

        public function isValid(): bool
        {
            return is_resource($this->stream);
        }

        public function __serialize(): array
        {
            throw new Exception("Serialization of 'StreamPollHandle' is not allowed");
        }

        public function __unserialize(array $data): void
        {
            throw new Exception("Unserialization of 'StreamPollHandle' is not allowed");
        }
    }
}
