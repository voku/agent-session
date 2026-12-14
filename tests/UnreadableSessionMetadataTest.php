<?php

declare(strict_types=1);

namespace voku\AgentSession\Tests;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use voku\AgentSession\Cli;
use voku\AgentSession\Session;
use voku\AgentSession\SessionListing;
use voku\AgentSession\SessionStatus;
use voku\AgentSession\SessionStore;
use voku\AgentSession\UnreadableSessionEntry;
use voku\AgentSession\UnreadableSessionMetadata;
use voku\AgentSession\UnsupportedSessionMetadataVersion;
use voku\AgentSession\UnsupportedSessionVersionEntry;

final class UnreadableSessionMetadataTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/agent-session-unreadable-' . bin2hex(random_bytes(8));
        mkdir($this->root, 0777, true);
    }

    protected function tearDown(): void
    {
        if (!is_dir($this->root)) {
            return;
        }

        foreach (new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->root, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        ) as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($this->root);
    }

    /**
     * The directory name proves nothing about the task: `rehydrate()` accepts
     * any path-safe id for any task, so an id that reads like TASK-B's slug can
     * hold TASK-A's governed Session. An unreadable entry therefore fails every
     * task-scoped lookup closed, with a typed exception naming it.
     */
    public function testUnreadableSessionFailsTaskScopedLookupsClosedWhateverItsIdLooksLike(): void
    {
        $store = new SessionStore();
        $hidden = $store->rehydrate($this->root, '2026-01-01-task-b', 'TASK-A');
        $store->setStatus($hidden, SessionStatus::DONE);
        $store->create($this->root, 'TASK-A', 'task-a');
        $this->corrupt($hidden);

        foreach ([
            'allForTask' => fn () => $store->allForTask($this->root, 'TASK-A'),
            'openForTask' => fn () => $store->openForTask($this->root, 'TASK-A'),
            'activeForTask' => fn () => $store->activeForTask($this->root, 'TASK-A'),
            'activeForTask (other task)' => fn () => $store->activeForTask($this->root, 'TASK-B'),
        ] as $lookup => $call) {
            try {
                $call();
                self::fail($lookup . ' must fail closed on unreadable Session metadata.');
            } catch (UnreadableSessionMetadata $exception) {
                self::assertSame([$hidden->id], $exception->sessionIds(), $lookup);
                self::assertSame([$hidden->path], $exception->paths(), $lookup);
                self::assertSame([$hidden->path . '/session.json'], $exception->metadataPaths(), $lookup);
                self::assertNotNull($exception->taskId, $lookup);
                self::assertStringContainsString('Invalid session metadata in ' . $hidden->path . '/session.json', $exception->getMessage());
            }
        }
    }

    public function testTypedExceptionStaysARuntimeExceptionForExistingCallers(): void
    {
        $store = new SessionStore();
        $this->corrupt($store->create($this->root, 'TASK-B'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid session metadata in');
        $store->activeForTask($this->root, 'TASK-A');
    }

    public function testGovernedAllocationFailsClosedButAnExperimentIsNotBlocked(): void
    {
        $store = new SessionStore();
        $this->corrupt($store->create($this->root, 'TASK-B', 'broken'));

        try {
            $store->create($this->root, 'TASK-A', 'governed');
            self::fail('Governed allocation must not prove "no open Session" past unreadable metadata.');
        } catch (UnreadableSessionMetadata $exception) {
            self::assertSame('TASK-A', $exception->taskId);
        }

        self::assertTrue($store->create($this->root, 'TASK-A', 'experiment', null, null, true)->ephemeral);
    }

    public function testLoadOfTheUnreadableSessionStillThrows(): void
    {
        $store = new SessionStore();
        $session = $store->create($this->root, 'TASK-B');
        $this->corrupt($session);

        try {
            $store->load($this->root, $session->id);
            self::fail('load() must throw for unreadable metadata.');
        } catch (UnreadableSessionMetadata $exception) {
            self::assertSame([$session->id], $exception->sessionIds());
            self::assertNull($exception->taskId);
            self::assertStringStartsWith('Invalid session metadata in ' . $session->path . '/session.json: ', $exception->getMessage());
        }

        file_put_contents($session->path . '/session.json', '"just a string"');
        $this->expectException(UnreadableSessionMetadata::class);
        $this->expectExceptionMessage('metadata is not a JSON object');
        $store->load($this->root, $session->id);
    }

    public function testAllFailsClosedListingEveryUnreadableSession(): void
    {
        $store = new SessionStore();
        $store->create($this->root, 'TASK-A', 'fine');
        $first = $store->create($this->root, 'TASK-B', 'broken-one');
        $second = $store->create($this->root, 'TASK-C', 'broken-two');
        $this->corrupt($first);
        $this->corrupt($second);

        try {
            $store->all($this->root);
            self::fail('all() must not return a partial list.');
        } catch (UnreadableSessionMetadata $exception) {
            self::assertSame([$first->id, $second->id], $exception->sessionIds());
            self::assertNull($exception->taskId);
        }
    }

    public function testReadableAndUnreadableReportBothSidesWithoutThrowing(): void
    {
        $store = new SessionStore();
        $fine = $store->create($this->root, 'TASK-A', 'fine');
        $broken = $store->create($this->root, 'TASK-B', 'broken');
        $this->corrupt($broken);
        mkdir($this->root . '/not-a-session');

        self::assertSame([$fine->id], array_map(
            static fn (Session $session): string => $session->id,
            $store->readable($this->root),
        ));

        $unreadable = $store->unreadable($this->root);
        self::assertCount(1, $unreadable);
        self::assertInstanceOf(UnreadableSessionEntry::class, $unreadable[0]);
        self::assertSame($broken->id, $unreadable[0]->id);
        self::assertSame($broken->path, $unreadable[0]->path);
        self::assertSame($broken->path . '/session.json', $unreadable[0]->metadataPath);
        self::assertNotSame('', $unreadable[0]->reason);
        self::assertSame($broken->id, $unreadable[0]->toArray()['id']);

        self::assertSame([], $store->unreadable($this->root . '/missing'));
        self::assertSame([], $store->readable($this->root . '/missing'));
    }

    public function testPruneSkipsAndKeepsAnUnreadableSession(): void
    {
        $store = new SessionStore();
        $old = $store->create($this->root, 'TASK-A', 'old');
        $store->setStatus($old, SessionStatus::DONE);
        $this->backdate($old);
        $broken = $store->create($this->root, 'TASK-B', 'broken');
        $store->setStatus($broken, SessionStatus::DONE);
        $this->backdate($broken);
        $this->corrupt($broken);

        self::assertSame([$old->id], $store->prune($this->root, 30, [SessionStatus::DONE], true));
        self::assertSame([$old->id], $store->prune($this->root, 30, [SessionStatus::DONE]));

        self::assertFalse(is_dir($old->path));
        self::assertFileExists($broken->path . '/session.json');
        self::assertSame([$broken->id], array_map(
            static fn (UnreadableSessionEntry $entry): string => $entry->id,
            $store->unreadable($this->root),
        ));
    }

    /**
     * An unsupported schema version decodes; it was written by an owner this
     * store does not understand. It keeps its own exception everywhere and is
     * not reported as unreadable.
     */
    public function testUnsupportedSchemaVersionKeepsItsOwnException(): void
    {
        $store = new SessionStore();
        $session = $store->create($this->root, 'TASK-B');
        $path = $session->path . '/session.json';
        $metadata = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($metadata);
        $metadata['schema_version'] = '9.9';
        file_put_contents($path, json_encode($metadata, JSON_THROW_ON_ERROR));

        self::assertSame([], $store->unreadable($this->root));
        foreach ([
            'all' => fn () => $store->all($this->root),
            'readable' => fn () => $store->readable($this->root),
            'activeForTask' => fn () => $store->activeForTask($this->root, 'TASK-A'),
            'prune' => fn () => $store->prune($this->root, 0, [SessionStatus::ACTIVE], true),
        ] as $call => $invoke) {
            try {
                $invoke();
                self::fail($call . ' must keep failing closed on an unsupported schema version.');
            } catch (UnsupportedSessionMetadataVersion $exception) {
                self::assertStringContainsString('9.9', $exception->getMessage(), $call);
            }
        }
    }

    /**
     * One Session this store cannot use must not hide the others from a report
     * (voku/agent-loop#1689): `listing()` sorts every Session directory into one
     * of three groups and throws for none of them.
     */
    public function testListingSortsEverySessionIntoReadableUnreadableAndUnsupportedWithoutThrowing(): void
    {
        $store = new SessionStore();
        $fine = $store->create($this->root, 'TASK-A', 'a-fine');
        $broken = $store->create($this->root, 'TASK-B', 'b-broken');
        $newer = $store->create($this->root, 'TASK-C', 'c-newer');
        $unversioned = $store->create($this->root, 'TASK-D', 'd-unversioned');
        $this->corrupt($broken);
        $this->declareVersion($newer, '9.9');
        $this->declareVersion($unversioned, null);
        mkdir($this->root . '/not-a-session');

        $listing = $store->listing($this->root);

        self::assertInstanceOf(SessionListing::class, $listing);
        self::assertSame([$fine->id], array_map(static fn (Session $session): string => $session->id, $listing->sessions));
        self::assertSame('TASK-A', $listing->sessions[0]->taskId);

        self::assertCount(1, $listing->unreadable);
        self::assertSame($broken->id, $listing->unreadable[0]->id);
        self::assertSame($broken->path . '/session.json', $listing->unreadable[0]->metadataPath);

        self::assertCount(2, $listing->unsupported);
        self::assertInstanceOf(UnsupportedSessionVersionEntry::class, $listing->unsupported[0]);
        self::assertSame($newer->id, $listing->unsupported[0]->id);
        self::assertSame($newer->path, $listing->unsupported[0]->path);
        self::assertSame($newer->path . '/session.json', $listing->unsupported[0]->metadataPath);
        self::assertSame('9.9', $listing->unsupported[0]->declaredVersion);
        self::assertSame($unversioned->id, $listing->unsupported[1]->id);
        self::assertNull($listing->unsupported[1]->declaredVersion);

        // INFO: the non-throwing halves agree with it where they do not throw.
        self::assertEquals($listing->unreadable, $store->unreadable($this->root));

        $empty = $store->listing($this->root . '/missing');
        self::assertSame([], $empty->sessions);
        self::assertSame([], $empty->unreadable);
        self::assertSame([], $empty->unsupported);
    }

    /**
     * `listing()` is additive. In the store it can render, every lookup that
     * failed closed before still does, with the same exception and message.
     */
    public function testListingDoesNotRelaxTheFailClosedLookups(): void
    {
        $store = new SessionStore();
        $store->create($this->root, 'TASK-A', 'a-fine');
        $broken = $store->create($this->root, 'TASK-B', 'b-broken');
        $newer = $store->create($this->root, 'TASK-C', 'c-newer');
        $newest = $store->create($this->root, 'TASK-D', 'd-newest');
        $this->corrupt($broken);
        $this->declareVersion($newer, '9.9');
        $this->declareVersion($newest, '8.8');
        self::assertCount(1, $store->listing($this->root)->sessions);
        self::assertSame(
            [$newer->id, $newest->id],
            array_map(static fn (UnsupportedSessionVersionEntry $entry): string => $entry->id, $store->listing($this->root)->unsupported),
        );

        try {
            $store->load($this->root, $newest->id);
            self::fail('load() must name the Session it was asked for.');
        } catch (UnsupportedSessionMetadataVersion $exception) {
            self::assertSame($newest->path . '/session.json', $exception->metadataPath);
            self::assertSame('8.8', $exception->declaredVersion);
        }

        // INFO: with several unsupported Sessions, every store-wide lookup names
        // the first by directory name, as 0.7.4 did.
        $expected = sprintf(
            'Unsupported Session metadata schema version 9.9 in %s/session.json; supported versions are 1.0 and 1.1.',
            $newer->path,
        );
        foreach ([
            'load' => fn () => $store->load($this->root, $newer->id),
            'all' => fn () => $store->all($this->root),
            'readable' => fn () => $store->readable($this->root),
            'allForTask' => fn () => $store->allForTask($this->root, 'TASK-A'),
            'openForTask' => fn () => $store->openForTask($this->root, 'TASK-A'),
            'activeForTask' => fn () => $store->activeForTask($this->root, 'TASK-A'),
            'create' => fn () => $store->create($this->root, 'TASK-A', 'second'),
            'prune' => fn () => $store->prune($this->root, 0, [SessionStatus::ACTIVE]),
        ] as $call => $invoke) {
            try {
                $invoke();
                self::fail($call . ' must keep failing closed on an unsupported schema version.');
            } catch (UnsupportedSessionMetadataVersion $exception) {
                self::assertSame($expected, $exception->getMessage(), $call);
                self::assertSame($newer->path . '/session.json', $exception->metadataPath, $call);
                self::assertSame('9.9', $exception->declaredVersion, $call);
            }
        }

        self::assertSame([$broken->id], array_map(
            static fn (UnreadableSessionEntry $entry): string => $entry->id,
            $store->unreadable($this->root),
        ));
        self::assertCount(1, $store->listing($this->root)->sessions, 'The refused prune and create changed the store.');
    }

    public function testCliListNamesAnUnsupportedVersionSessionButTaskListAndPruneStayFailClosed(): void
    {
        $store = new SessionStore();
        $fine = $store->create($this->root, 'TASK-A', 'a-fine');
        $store->setStatus($fine, SessionStatus::DONE);
        $this->backdate($fine);
        $broken = $store->create($this->root, 'TASK-B', 'b-broken');
        $newer = $store->create($this->root, 'TASK-C', 'c-newer');
        $this->corrupt($broken);
        $this->declareVersion($newer, '9.9');

        [$exit, $out, $err] = $this->cli(['list', '--root', $this->root]);
        self::assertSame(0, $exit, $err);
        self::assertMatchesRegularExpression('/^' . preg_quote($fine->id, '/') . '\s+done\s+task=TASK-A /m', $out);
        self::assertMatchesRegularExpression('/^' . preg_quote($broken->id, '/') . '\s+unreadable\s+path=/m', $out);
        self::assertMatchesRegularExpression(
            '/^' . preg_quote($newer->id, '/') . '\s+unsupported\s+path=' . preg_quote($newer->path . '/session.json', '/') . ' schema_version=9\.9$/m',
            $out,
        );

        [$exit, , $err] = $this->cli(['list', '--task', 'TASK-A', '--root', $this->root]);
        self::assertSame(1, $exit);
        self::assertStringContainsString('Unsupported Session metadata schema version 9.9', $err);

        [$exit, , $err] = $this->cli(['prune', '--root', $this->root]);
        self::assertSame(1, $exit);
        self::assertStringContainsString('Unsupported Session metadata schema version 9.9', $err);
        self::assertDirectoryExists($fine->path);
    }

    public function testCliListReportsUnreadableSessionsAndPruneNamesWhatItSkipped(): void
    {
        $store = new SessionStore();
        $fine = $store->create($this->root, 'TASK-A', 'fine');
        $broken = $store->create($this->root, 'TASK-B', 'broken');
        $this->corrupt($broken);

        [$exit, $out] = $this->cli(['list', '--root', $this->root]);
        self::assertSame(0, $exit);
        self::assertStringContainsString($fine->id, $out);
        self::assertMatchesRegularExpression('/^' . preg_quote($broken->id, '/') . '\s+unreadable\s+path=/m', $out);

        [$exit, , $err] = $this->cli(['list', '--task', 'TASK-A', '--root', $this->root]);
        self::assertSame(1, $exit);
        self::assertStringContainsString('Invalid session metadata in', $err);

        [$exit, $out] = $this->cli(['prune', '--root', $this->root, '--dry-run']);
        self::assertSame(0, $exit);
        self::assertStringContainsString('Skipped 1 unreadable session(s)', $out);
        self::assertStringContainsString('- ' . $broken->id . ' (', $out);
    }

    /**
     * @param list<string> $args
     * @return array{int, string, string}
     */
    private function cli(array $args): array
    {
        $out = fopen('php://memory', 'w+b');
        $err = fopen('php://memory', 'w+b');
        self::assertIsResource($out);
        self::assertIsResource($err);

        $exit = (new Cli(null, null, $out, $err))->run(['agent-session', ...$args]);
        rewind($out);
        rewind($err);

        return [$exit, (string) stream_get_contents($out), (string) stream_get_contents($err)];
    }

    private function corrupt(Session $session): void
    {
        file_put_contents($session->path . '/session.json', '{"schema_version": "1.1", "task_id": ');
    }

    /** Rewrite the declared `schema_version`; null removes the field. */
    private function declareVersion(Session $session, ?string $version): void
    {
        $path = $session->path . '/session.json';
        $metadata = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($metadata);
        if ($version === null) {
            unset($metadata['schema_version']);
        } else {
            $metadata['schema_version'] = $version;
        }
        file_put_contents($path, json_encode($metadata, JSON_THROW_ON_ERROR));
    }

    private function backdate(Session $session): void
    {
        $path = $session->path . '/session.json';
        $metadata = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($metadata);
        $metadata['updated_at'] = '2000-01-01T00:00:00+00:00';
        file_put_contents($path, json_encode($metadata, JSON_THROW_ON_ERROR));
    }
}
