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
    final class Context
    {
        private Backend $backend;

        /**
         * @var \SplObjectStorage<Watcher, null>
         */
        private \SplObjectStorage $watchers;

        public function __construct(Backend $backend = Backend::Auto)
        {
            if (!$backend->isAvailable()) {
                throw new BackendUnavailableException(\sprintf('Backend "%s" is not available.', $backend->name));
            }

            $this->backend = Backend::Auto === $backend ? Backend::Poll : $backend;
            $this->watchers = new \SplObjectStorage();
        }

        public function getBackend(): Backend
        {
            return $this->backend;
        }

        public function add(Handle $handle, array $events, mixed $data = null): Watcher
        {
            if (!$handle instanceof \StreamPollHandle) {
                throw new InvalidHandleException(\sprintf('Handle of type "%s" is not supported by the polyfill; only %s is.', \get_class($handle), \StreamPollHandle::class));
            }

            if (!$handle->isValid()) {
                throw new InvalidHandleException('Handle is no longer valid.');
            }

            foreach ($events as $i => $event) {
                if (!$event instanceof Event) {
                    throw new \TypeError(\sprintf('%s(): Argument #2 ($events)[%d] must be of type %s, %s given', __METHOD__, $i, Event::class, get_debug_type($event)));
                }
            }

            $stream = $handle->getStream();
            foreach ($this->watchers as $existing) {
                if ($existing->getHandle() === $handle
                    || ($existing->getHandle() instanceof \StreamPollHandle && $existing->getHandle()->getStream() === $stream)
                ) {
                    throw new HandleAlreadyWatchedException('Handle already added');
                }
            }

            static $create;
            $create ??= \Closure::bind(
                static fn (Context $ctx, Handle $h, array $e, mixed $d): Watcher => new Watcher($ctx, $h, $e, $d),
                null,
                Watcher::class,
            );
            $watcher = $create($this, $handle, $events, $data);
            $this->watchers[$watcher] = null;

            return $watcher;
        }

        public function wait(?int $timeoutSeconds = null, int $timeoutMicroseconds = 0, ?int $maxEvents = null): array
        {
            static $setTriggered, $clearContext;
            $setTriggered ??= \Closure::bind(
                static function (Watcher $w, array $events): void { $w->triggeredEvents = $events; },
                null,
                Watcher::class,
            );
            $clearContext ??= \Closure::bind(
                static function (Watcher $w): void { $w->context = null; },
                null,
                Watcher::class,
            );

            foreach ($this->watchers as $watcher) {
                $setTriggered($watcher, []);
            }

            $read = $write = $except = [];
            $byId = [];

            foreach ($this->watchers as $watcher) {
                $handle = $watcher->getHandle();
                if (!$handle instanceof \StreamPollHandle || !$handle->isValid()) {
                    continue;
                }

                $stream = $handle->getStream();
                $id = get_resource_id($stream);
                $byId[$id] = $watcher;

                $read[$id] = $stream;
                $except[$id] = $stream;

                foreach ($watcher->getWatchedEvents() as $event) {
                    if (Event::Write === $event) {
                        $write[$id] = $stream;
                        break;
                    }
                }
            }

            if (!$byId) {
                if (null !== $timeoutSeconds) {
                    $micros = $timeoutSeconds * 1_000_000 + $timeoutMicroseconds;
                    if ($micros > 0) {
                        usleep($micros);
                    }
                }

                return [];
            }

            $readCopy = $read;
            $writeCopy = $write;
            $exceptCopy = $except;

            $result = @stream_select($readCopy, $writeCopy, $exceptCopy, $timeoutSeconds, $timeoutMicroseconds);

            if (false === $result) {
                $error = error_get_last();
                if ($error && false !== stripos($error['message'], 'interrupt')) {
                    return [];
                }
                throw new FailedPollWaitException($error['message'] ?? 'stream_select() failed');
            }

            if (0 === $result) {
                return [];
            }

            $triggered = [];
            foreach ($byId as $id => $watcher) {
                $isReadable = isset($readCopy[$id]);
                $isWritable = isset($writeCopy[$id]);
                $hasOob = isset($exceptCopy[$id]);

                if (!$isReadable && !$isWritable && !$hasOob) {
                    continue;
                }

                $watched = $watcher->getWatchedEvents();
                $stream = $watcher->getHandle()->getStream();
                $events = [];

                if ($isReadable) {
                    $peek = @stream_socket_recvfrom($stream, 1, \STREAM_PEEK);
                    if ('' === $peek) {
                        $events[] = Event::HangUp;
                        if (\in_array(Event::ReadHangUp, $watched, true)) {
                            $events[] = Event::ReadHangUp;
                        }
                    } elseif (\in_array(Event::Read, $watched, true)) {
                        $events[] = Event::Read;
                    }
                }

                if ($isWritable && \in_array(Event::Write, $watched, true)) {
                    $events[] = Event::Write;
                }

                if ($hasOob) {
                    $events[] = Event::Error;
                }

                if ($events) {
                    $setTriggered($watcher, $events);
                    $triggered[] = $watcher;
                }
            }

            if (null !== $maxEvents && \count($triggered) > $maxEvents) {
                for ($i = $maxEvents, $n = \count($triggered); $i < $n; ++$i) {
                    $setTriggered($triggered[$i], []);
                }
                $triggered = \array_slice($triggered, 0, $maxEvents);
            }

            foreach ($triggered as $watcher) {
                foreach ($watcher->getWatchedEvents() as $event) {
                    if (Event::OneShot === $event) {
                        unset($this->watchers[$watcher]);
                        $clearContext($watcher);
                        break;
                    }
                }
            }

            return $triggered;
        }

        public function __serialize(): array
        {
            throw new \Exception("Serialization of 'Io\\Poll\\Context' is not allowed");
        }

        public function __unserialize(array $data): void
        {
            throw new \Exception("Unserialization of 'Io\\Poll\\Context' is not allowed");
        }
    }
}
