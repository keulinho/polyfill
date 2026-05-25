<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Io\Poll;

if (\PHP_VERSION_ID < 80600 && \PHP_VERSION_ID >= 80100) {
    final class Watcher
    {
        private array $triggeredEvents = [];

        private function __construct(
            private ?Context $context,
            private readonly Handle $handle,
            private array $events,
            private mixed $data,
        ) {
        }

        public function getHandle(): Handle
        {
            return $this->handle;
        }

        public function getWatchedEvents(): array
        {
            return $this->events;
        }

        public function getTriggeredEvents(): array
        {
            return $this->triggeredEvents;
        }

        public function getData(): mixed
        {
            return $this->data;
        }

        public function hasTriggered(Event $event): bool
        {
            return \in_array($event, $this->triggeredEvents, true);
        }

        public function isActive(): bool
        {
            return null !== $this->context;
        }

        public function modify(array $events, mixed $data = null): void
        {
            $this->ensureActive();
            $this->events = $events;
            $this->data = $data;
        }

        public function modifyEvents(array $events): void
        {
            $this->ensureActive();
            $this->events = $events;
        }

        public function modifyData(mixed $data): void
        {
            $this->ensureActive();
            $this->data = $data;
        }

        public function remove(): void
        {
            $this->ensureActive();
            static $detach;
            $detach ??= \Closure::bind(
                static function (Context $ctx, Watcher $w): void { unset($ctx->watchers[$w]); },
                null,
                Context::class,
            );
            $context = $this->context;
            $this->context = null;
            $detach($context, $this);
        }

        public function __serialize(): array
        {
            throw new \Exception("Serialization of 'Io\\Poll\\Watcher' is not allowed");
        }

        public function __unserialize(array $data): void
        {
            throw new \Exception("Unserialization of 'Io\\Poll\\Watcher' is not allowed");
        }

        private function ensureActive(): void
        {
            if (null === $this->context) {
                throw new InactiveWatcherException('Watcher is no longer registered.');
            }
        }
    }
}
