<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfony\Polyfill\Tests\Php86;

use Io\IoException;
use Io\Poll\Backend;
use Io\Poll\BackendUnavailableException;
use Io\Poll\Context;
use Io\Poll\Event;
use Io\Poll\FailedPollOperationException;
use Io\Poll\Handle;
use Io\Poll\HandleAlreadyWatchedException;
use Io\Poll\InactiveWatcherException;
use Io\Poll\InvalidHandleException;
use Io\Poll\PollException;
use Io\Poll\Watcher;
use PHPUnit\Framework\TestCase;

/**
 * @requires PHP >= 8.1
 */
class PollTest extends TestCase
{
    public function testBackendEnumCases()
    {
        $this->assertTrue(enum_exists(Backend::class));

        $names = array_column(Backend::cases(), 'name');
        $this->assertContains('Auto', $names);
        $this->assertContains('Poll', $names);
        $this->assertContains('Epoll', $names);
        $this->assertContains('Kqueue', $names);
        $this->assertContains('EventPorts', $names);
        $this->assertContains('WSAPoll', $names);
    }

    public function testBackendAutoAndPollAreAvailable()
    {
        $this->assertTrue((Backend::Auto)->isAvailable());
        $this->assertTrue((Backend::Poll)->isAvailable());
    }

    public function testBackendUnavailableInPolyfill()
    {
        $this->assertFalse((Backend::Epoll)->isAvailable());
        $this->assertFalse((Backend::Kqueue)->isAvailable());
        $this->assertFalse((Backend::EventPorts)->isAvailable());
        $this->assertFalse((Backend::WSAPoll)->isAvailable());
    }

    public function testBackendGetAvailableBackends()
    {
        $available = Backend::getAvailableBackends();
        $this->assertContains((Backend::Auto), $available);
        $this->assertContains((Backend::Poll), $available);
        $this->assertNotContains((Backend::Epoll), $available);
    }

    public function testBackendSupportsEdgeTriggering()
    {
        $this->assertFalse((Backend::Auto)->supportsEdgeTriggering());
        $this->assertFalse((Backend::Poll)->supportsEdgeTriggering());
    }

    public function testEventEnumCases()
    {
        $this->assertTrue(enum_exists(Event::class));

        $names = array_column(Event::cases(), 'name');
        $this->assertContains('Read', $names);
        $this->assertContains('Write', $names);
        $this->assertContains('Error', $names);
        $this->assertContains('HangUp', $names);
        $this->assertContains('ReadHangUp', $names);
        $this->assertContains('OneShot', $names);
        $this->assertContains('EdgeTriggered', $names);
    }

    public function testHandleIsInterface()
    {
        $this->assertTrue(interface_exists(Handle::class));
    }

    public function testStreamPollHandleImplementsHandle()
    {
        $stream = fopen('php://temp', 'r+');
        $handle = new \StreamPollHandle($stream);
        $this->assertInstanceOf(Handle::class, $handle);
        $this->assertSame($stream, $handle->getStream());
        $this->assertTrue($handle->isValid());
        fclose($stream);
        $this->assertFalse($handle->isValid());
    }

    public function testStreamPollHandleRejectsNonStream()
    {
        $this->expectException(\TypeError::class);
        new \StreamPollHandle('not a stream');
    }

    public function testExceptionHierarchy()
    {
        $this->assertTrue(class_exists(IoException::class));
        $this->assertTrue(class_exists(PollException::class));
        $this->assertTrue(class_exists(FailedPollOperationException::class));
        $this->assertTrue(class_exists(BackendUnavailableException::class));
        $this->assertTrue(class_exists(InactiveWatcherException::class));
        $this->assertTrue(class_exists(HandleAlreadyWatchedException::class));
        $this->assertTrue(class_exists(InvalidHandleException::class));

        $this->assertTrue(is_subclass_of(PollException::class, IoException::class));
        $this->assertTrue(is_subclass_of(FailedPollOperationException::class, PollException::class));
        $this->assertTrue(is_subclass_of(BackendUnavailableException::class, PollException::class));
        $this->assertTrue(is_subclass_of(InactiveWatcherException::class, PollException::class));
        $this->assertTrue(is_subclass_of(HandleAlreadyWatchedException::class, PollException::class));
        $this->assertTrue(is_subclass_of(InvalidHandleException::class, PollException::class));

        $this->assertTrue(is_subclass_of(IoException::class, \Exception::class));
    }

    public function testErrorConstantsOnFailedPollOperationException()
    {
        $constants = [
            'ERROR_NONE', 'ERROR_SYSTEM', 'ERROR_NOMEM', 'ERROR_INVALID',
            'ERROR_EXISTS', 'ERROR_NOTFOUND', 'ERROR_TIMEOUT', 'ERROR_INTERRUPTED',
            'ERROR_PERMISSION', 'ERROR_TOOBIG', 'ERROR_AGAIN', 'ERROR_NOSUPPORT',
        ];

        foreach ($constants as $const) {
            $this->assertTrue(
                \defined(FailedPollOperationException::class.'::'.$const),
                "FailedPollOperationException::$const is defined"
            );
        }
    }

    public function testContextDefaultBackendIsPoll()
    {
        $context = new Context();
        $this->assertSame(Backend::Poll, $context->getBackend());
    }

    public function testContextExplicitPollBackend()
    {
        $context = new Context(Backend::Poll);
        $this->assertSame(Backend::Poll, $context->getBackend());
    }

    public function testContextUnavailableBackendThrows()
    {
        $this->expectException(BackendUnavailableException::class);
        new Context(Backend::Epoll);
    }

    public function testContextAddReturnsWatcher()
    {
        $stream = fopen('php://temp', 'r+');
        $handle = new \StreamPollHandle($stream);
        $context = new Context();

        $watcher = $context->add($handle, [Event::Read], 'user data');

        $this->assertInstanceOf(Watcher::class, $watcher);
        $this->assertSame($handle, $watcher->getHandle());
        $this->assertSame([Event::Read], $watcher->getWatchedEvents());
        $this->assertSame('user data', $watcher->getData());
        $this->assertTrue($watcher->isActive());
        $this->assertSame([], $watcher->getTriggeredEvents());

        fclose($stream);
    }

    public function testContextAddDuplicateHandleThrows()
    {
        $stream = fopen('php://temp', 'r+');
        $handle = new \StreamPollHandle($stream);
        $context = new Context();
        $context->add($handle, [Event::Read]);

        $this->expectException(HandleAlreadyWatchedException::class);
        try {
            $context->add($handle, [Event::Write]);
        } finally {
            fclose($stream);
        }
    }

    public function testContextAddInvalidHandleThrows()
    {
        $stream = fopen('php://temp', 'r+');
        fclose($stream);
        $handle = new \StreamPollHandle($stream);
        $context = new Context();

        $this->expectException(InvalidHandleException::class);
        $context->add($handle, [Event::Read]);
    }

    public function testWaitImmediateTimeoutReturnsEmpty()
    {
        [$r, $w] = stream_socket_pair(\STREAM_PF_UNIX, \STREAM_SOCK_STREAM, \STREAM_IPPROTO_IP);
        $handle = new \StreamPollHandle($r);
        $context = new Context();
        $context->add($handle, [Event::Read]);

        $result = $context->wait(0, 0);

        $this->assertSame([], $result);
        fclose($r);
        fclose($w);
    }

    public function testWaitDetectsReadable()
    {
        [$r, $w] = stream_socket_pair(\STREAM_PF_UNIX, \STREAM_SOCK_STREAM, \STREAM_IPPROTO_IP);
        fwrite($w, 'hello');

        $context = new Context();
        $handle = new \StreamPollHandle($r);
        $watcher = $context->add($handle, [Event::Read]);

        $result = $context->wait(0, 0);

        $this->assertCount(1, $result);
        $this->assertSame($watcher, $result[0]);
        $this->assertTrue($watcher->hasTriggered(Event::Read));
        $this->assertContains(Event::Read, $watcher->getTriggeredEvents());

        fclose($r);
        fclose($w);
    }

    public function testWaitDetectsWritable()
    {
        [$r, $w] = stream_socket_pair(\STREAM_PF_UNIX, \STREAM_SOCK_STREAM, \STREAM_IPPROTO_IP);

        $context = new Context();
        $handle = new \StreamPollHandle($w);
        $watcher = $context->add($handle, [Event::Write]);

        $result = $context->wait(0, 0);

        $this->assertCount(1, $result);
        $this->assertSame($watcher, $result[0]);
        $this->assertTrue($watcher->hasTriggered(Event::Write));

        fclose($r);
        fclose($w);
    }

    public function testWaitBlocksUntilTimeoutWithNoEvents()
    {
        [$r, $w] = stream_socket_pair(\STREAM_PF_UNIX, \STREAM_SOCK_STREAM, \STREAM_IPPROTO_IP);
        $handle = new \StreamPollHandle($r);
        $context = new Context();
        $context->add($handle, [Event::Read]);

        $start = hrtime(true);
        $result = $context->wait(0, 50000);
        $elapsed = (hrtime(true) - $start) / 1000000;

        $this->assertSame([], $result);
        $this->assertGreaterThanOrEqual(40, $elapsed);

        fclose($r);
        fclose($w);
    }

    public function testWaitDetectsHangUpAutomatically()
    {
        [$r, $w] = stream_socket_pair(\STREAM_PF_UNIX, \STREAM_SOCK_STREAM, \STREAM_IPPROTO_IP);

        $context = new Context();
        $handle = new \StreamPollHandle($r);
        $watcher = $context->add($handle, [Event::Read]);

        fclose($w);

        $result = $context->wait(0, 0);

        $this->assertCount(1, $result);
        $triggered = $watcher->getTriggeredEvents();
        $this->assertNotEmpty($triggered);

        fclose($r);
    }

    public function testWaitMaxEventsLimitsReturn()
    {
        [$r1, $w1] = stream_socket_pair(\STREAM_PF_UNIX, \STREAM_SOCK_STREAM, \STREAM_IPPROTO_IP);
        [$r2, $w2] = stream_socket_pair(\STREAM_PF_UNIX, \STREAM_SOCK_STREAM, \STREAM_IPPROTO_IP);
        fwrite($w1, 'a');
        fwrite($w2, 'b');

        $context = new Context();
        $context->add(new \StreamPollHandle($r1), [Event::Read]);
        $context->add(new \StreamPollHandle($r2), [Event::Read]);

        $result = $context->wait(0, 0, 1);
        $this->assertCount(1, $result);

        fclose($r1);
        fclose($w1);
        fclose($r2);
        fclose($w2);
    }

    public function testWatcherRemove()
    {
        $stream = fopen('php://temp', 'r+');
        $handle = new \StreamPollHandle($stream);
        $context = new Context();
        $watcher = $context->add($handle, [Event::Read]);

        $this->assertTrue($watcher->isActive());
        $watcher->remove();
        $this->assertFalse($watcher->isActive());

        $watcher2 = $context->add($handle, [Event::Read]);
        $this->assertTrue($watcher2->isActive());

        fclose($stream);
    }

    public function testWatcherRemoveTwiceThrows()
    {
        $stream = fopen('php://temp', 'r+');
        $handle = new \StreamPollHandle($stream);
        $context = new Context();
        $watcher = $context->add($handle, [Event::Read]);
        $watcher->remove();

        $this->expectException(InactiveWatcherException::class);
        try {
            $watcher->remove();
        } finally {
            fclose($stream);
        }
    }

    public function testWatcherModifyEvents()
    {
        $stream = fopen('php://temp', 'r+');
        $handle = new \StreamPollHandle($stream);
        $context = new Context();
        $watcher = $context->add($handle, [Event::Read]);

        $watcher->modifyEvents([Event::Write]);
        $this->assertSame([Event::Write], $watcher->getWatchedEvents());

        fclose($stream);
    }

    public function testWatcherModifyData()
    {
        $stream = fopen('php://temp', 'r+');
        $handle = new \StreamPollHandle($stream);
        $context = new Context();
        $watcher = $context->add($handle, [Event::Read], 'old');

        $watcher->modifyData('new');
        $this->assertSame('new', $watcher->getData());
        $this->assertSame([Event::Read], $watcher->getWatchedEvents());

        fclose($stream);
    }

    public function testWatcherModifyBoth()
    {
        $stream = fopen('php://temp', 'r+');
        $handle = new \StreamPollHandle($stream);
        $context = new Context();
        $watcher = $context->add($handle, [Event::Read], 'old');

        $watcher->modify([Event::Write], 'new');
        $this->assertSame([Event::Write], $watcher->getWatchedEvents());
        $this->assertSame('new', $watcher->getData());

        fclose($stream);
    }

    public function testWatcherModifyAfterRemoveThrows()
    {
        $stream = fopen('php://temp', 'r+');
        $handle = new \StreamPollHandle($stream);
        $context = new Context();
        $watcher = $context->add($handle, [Event::Read]);
        $watcher->remove();

        $this->expectException(InactiveWatcherException::class);
        try {
            $watcher->modifyEvents([Event::Write]);
        } finally {
            fclose($stream);
        }
    }

    public function testWaitOneShotRemovesWatcher()
    {
        [$r, $w] = stream_socket_pair(\STREAM_PF_UNIX, \STREAM_SOCK_STREAM, \STREAM_IPPROTO_IP);
        fwrite($w, 'x');

        $context = new Context();
        $watcher = $context->add(new \StreamPollHandle($r), [Event::Read, Event::OneShot]);

        $result = $context->wait(0, 0);
        $this->assertCount(1, $result);
        $this->assertFalse($watcher->isActive());

        fclose($r);
        fclose($w);
    }

    public function testWatcherConstructorIsPrivate()
    {
        $ref = new \ReflectionMethod(Watcher::class, '__construct');
        $this->assertTrue($ref->isPrivate());
    }

    /**
     * @dataProvider provideNotSerializable
     */
    public function testNotSerializable(string $class, object $factory)
    {
        $instance = $factory instanceof \Closure ? $factory() : $factory;
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage("Serialization of '$class' is not allowed");
        serialize($instance);
    }

    public static function provideNotSerializable(): array
    {
        return [
            'Context' => ['Io\\Poll\\Context', new Context()],
            'StreamPollHandle' => ['StreamPollHandle', new \StreamPollHandle(fopen('php://temp', 'r+'))],
            'Watcher' => ['Io\\Poll\\Watcher', static function () {
                $ctx = new Context();

                return $ctx->add(new \StreamPollHandle(fopen('php://temp', 'r+')), [Event::Read]);
            }],
        ];
    }

    public function testTimeoutMicroOverflowIntoSeconds()
    {
        [$r, $w] = stream_socket_pair(\STREAM_PF_UNIX, \STREAM_SOCK_STREAM, \STREAM_IPPROTO_IP);
        $handle = new \StreamPollHandle($r);
        $context = new Context();
        $context->add($handle, [Event::Read]);

        $start = hrtime(true);
        $context->wait(0, 1100000);
        $elapsed = (hrtime(true) - $start) / 1000000;

        $this->assertGreaterThanOrEqual(1000, $elapsed);

        fclose($r);
        fclose($w);
    }
}
