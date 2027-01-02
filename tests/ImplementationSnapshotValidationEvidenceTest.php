<?php

declare(strict_types=1);

namespace voku\AgentSession\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use voku\AgentSession\SessionStore;
use voku\AgentSession\ValidationEvidenceStore;
use voku\AgentSession\ValidationStatus;

final class ImplementationSnapshotValidationEvidenceTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/agent-session-implementation-snapshot-' . bin2hex(random_bytes(6));
        mkdir($this->root, 0o775, true);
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

    public function testValidationEvidenceCarriesTheImplementationSnapshotItObserved(): void
    {
        $session = (new SessionStore())->create($this->root, 'LOOP-132');
        $snapshot = 'sha256:' . str_repeat('a', 64);
        $store = new ValidationEvidenceStore();

        $recorded = $store->record(
            $session,
            3,
            'vendor/bin/phpunit',
            ValidationStatus::PASSED,
            0,
            recordedBy: 'dogfood',
            implementationSnapshot: $snapshot,
        );

        self::assertSame($snapshot, $recorded->implementationSnapshot);
        self::assertSame($snapshot, $store->all($session)[0]->implementationSnapshot);
    }

    public function testValidationEvidenceCarriesTheCommitThatWasCheckedOut(): void
    {
        $session = (new SessionStore())->create($this->root, 'LOOP-133');
        $store = new ValidationEvidenceStore();
        $commit = str_repeat('b', 40);

        $recorded = $store->record($session, 1, 'vendor/bin/phpunit', ValidationStatus::PASSED, 0, headCommit: $commit);
        $store->record($session, 1, 'vendor/bin/phpunit', ValidationStatus::PASSED, 0);

        self::assertSame($commit, $recorded->headCommit);
        [$first, $second] = $store->all($session);
        self::assertSame($commit, $first->headCommit);
        self::assertSame($commit, $first->toArray()['head_commit']);
        self::assertNull($second->headCommit);
        self::assertArrayNotHasKey('head_commit', $second->toArray(), 'a record without a commit keeps its digest');
        self::assertStringContainsString('- Commit checked out: ' . $commit, (string) file_get_contents($session->path . '/validation.md'));
    }

    #[DataProvider('provideTextsThatAreNoCommit')]
    public function testACommitIsAFullCommitId(string $commit): void
    {
        $session = (new SessionStore())->create($this->root, 'LOOP-134');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('head_commit must be a full commit id.');
        (new ValidationEvidenceStore())->record($session, 1, 'vendor/bin/phpunit', ValidationStatus::PASSED, 0, headCommit: $commit);
    }

    /** @return iterable<string, array{string}> */
    public static function provideTextsThatAreNoCommit(): iterable
    {
        yield 'a short id' => ['bbbbbbb'];
        yield 'a branch' => ['main'];
        yield 'an id with a line break in it' => [str_repeat('b', 40) . "\nmain"];
    }
}
