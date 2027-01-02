<?php

declare(strict_types=1);

namespace voku\AgentSession\Tests;

use Composer\InstalledVersions;
use PHPUnit\Framework\TestCase;
use voku\AgentSession\Cli;
use voku\AgentSession\SessionStatus;
use voku\AgentSession\SessionStore;

final class CliTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/agent-session-cli-' . bin2hex(random_bytes(8));
        mkdir($this->root, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->root);
    }

    public function testWorkingMemoryLifecycleStillWorks(): void
    {
        self::assertSame(0, $this->invoke(['start', '--task', 'TASK-1', '--slug', 'flow', '--by', 'lars', '--root', $this->root]));
        $id = $this->firstSessionId();
        $store = new SessionStore();

        self::assertSame(0, $this->invoke(['checkpoint', $id, '--title', 'Discovery', '--root', $this->root]));
        self::assertSame(0, $this->invoke(['record', $id, '--kind', 'decision', '--title', 'Keep scope narrow', '--root', $this->root]));
        self::assertSame(0, $this->invoke(['claim', $id, '--by', 'mara', '--force', '--root', $this->root]));
        self::assertSame('mara', $store->load($this->root, $id)->claimedBy);
        self::assertSame(0, $this->invoke(['close', $id, '--status', 'done', '--root', $this->root]));
        self::assertSame(SessionStatus::DONE, $store->load($this->root, $id)->status);
    }

    public function testListPrintsJsonAndFiltersByStatus(): void
    {
        self::assertSame(0, $this->invoke(['start', '--task', 'TASK-1', '--root', $this->root]));
        self::assertSame(0, $this->invoke(['start', '--task', 'TASK-2', '--root', $this->root]));
        $store = new SessionStore();
        $store->close($store->allForTask($this->root, 'TASK-2')[0], SessionStatus::DONE);

        $payload = json_decode($this->printed(['list', '--format=json', '--status=active', '--root', $this->root]), true, 512, JSON_THROW_ON_ERROR);

        self::assertIsArray($payload);
        self::assertSame(['1.0', 'session-list', [], []], [$payload['schema_version'], $payload['type'], $payload['unreadable'], $payload['unsupported']]);
        self::assertSame([$store->allForTask($this->root, 'TASK-1')[0]->toArray()], $payload['sessions']);
    }

    public function testHelpNeverRunsTheCommand(): void
    {
        self::assertStringContainsString('Usage:', $this->printed(['list', '--help', '--root', $this->root]));
        self::assertStringContainsString('Usage:', $this->printed(['start', '--task', 'TASK-1', '--root', $this->root, '--help']));
        self::assertSame([], (new SessionStore())->listing($this->root)->sessions);
    }

    public function testTheBinaryWithoutACommandPrintsTheHelp(): void
    {
        foreach ([[], ['--root=' . $this->root], ['--root', $this->root]] as $args) {
            [$exit, $output] = $this->runBinary($args);

            self::assertSame(0, $exit, $output);
            self::assertStringContainsString('Usage:', $output);
        }
    }

    public function testTheBinaryPrintsTheInstalledVersion(): void
    {
        $version = InstalledVersions::getPrettyVersion('voku/agent-session');
        self::assertIsString($version);

        self::assertSame([0, 'agent-session ' . $version], $this->runBinary(['--version']));
    }

    public function testTheVersionIsFoundThroughComposersProxyFromASubdirectory(): void
    {
        // A path repository: the package is linked, has no vendor of its own, and the current directory has none either.
        $package = $this->root . '/package/bin';
        mkdir($package, 0o775, true);
        copy(dirname(__DIR__) . '/bin/agent-session', $package . '/agent-session');
        $proxy = $this->root . '/proxy.php';
        file_put_contents($proxy, sprintf(
            "<?php\n\$GLOBALS['_composer_autoload_path'] = %s;\nreturn include %s;\n",
            var_export(dirname(__DIR__) . '/vendor/autoload.php', true),
            var_export($package . '/agent-session', true),
        ));

        exec('cd ' . escapeshellarg($package) . ' && ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($proxy) . ' --version 2>&1', $output, $exit);

        self::assertSame(0, $exit, implode("\n", $output));
        self::assertStringContainsString('agent-session ' . InstalledVersions::getPrettyVersion('voku/agent-session'), implode("\n", $output));
    }

    public function testAHelpFlagInThePlaceOfAValueIsThatValue(): void
    {
        self::assertSame(0, $this->invoke(['start', '--task', 'TASK-1', '--root', $this->root]));
        $id = $this->firstSessionId();

        self::assertSame(0, $this->invoke(['checkpoint', $id, '--title', '-h', '--root', $this->root]));

        self::assertSame('-h', (new SessionStore())->load($this->root, $id)->checkpoints[0]['title'] ?? null);
        self::assertStringContainsString('Usage:', $this->printed(['checkpoint', '-h']));
    }

    public function testAPathThatIsNotUtf8DoesNotSuppressTheJsonList(): void
    {
        $root = $this->root . "/\xFF";
        if (!@mkdir($root)) {
            self::markTestSkipped('This filesystem takes only UTF-8 names.');
        }
        self::assertSame(0, $this->invoke(['start', '--task', 'TASK-1', '--root', $root]));
        mkdir($root . '/broken');
        file_put_contents($root . '/broken/session.json', '{');

        $payload = json_decode($this->printed(['list', '--format=json', '--root', $root]), true, 512, JSON_THROW_ON_ERROR);

        self::assertIsArray($payload);
        self::assertIsArray($payload['sessions']);
        self::assertIsArray($payload['unreadable']);
        self::assertSame([1, 1], [count($payload['sessions']), count($payload['unreadable'])]);
    }

    public function testAnUnknownOptionStatusOrFormatIsRefused(): void
    {
        foreach (['--stauts=active', '--status=actve', '--format=yaml'] as $option) {
            self::assertSame(1, $this->invoke(['list', $option, '--root', $this->root]), $option);
        }
        self::assertSame(1, $this->invoke(['start', '--task', 'TASK-1', '--ephemerel', '--root', $this->root]));
        self::assertSame([], (new SessionStore())->listing($this->root)->sessions);
    }

    public function testValueTakingLongOptionsAcceptEqualsFormWithoutWeakeningCheckpointOptionValidation(): void
    {
        self::assertSame(0, $this->invoke([
            'start',
            '--task=TASK-1',
            '--slug=equals-form',
            '--root=' . $this->root,
        ]));
        $id = $this->firstSessionId();
        $store = new SessionStore();

        self::assertSame(0, $this->invoke([
            'checkpoint', $id,
            '--title=review blindspots',
            '--body=Equals-form values are parsed instead of disappearing.',
            '--root=' . $this->root,
        ]));

        $session = $store->load($this->root, $id);
        $checkpoint = $session->checkpoints[count($session->checkpoints) - 1] ?? null;
        self::assertIsArray($checkpoint);
        self::assertSame('review blindspots', $checkpoint['title']);
        $checkpointFiles = glob($session->path . '/checkpoints/001-*.md');
        self::assertIsArray($checkpointFiles);
        self::assertCount(1, $checkpointFiles);
        $checkpointBody = file_get_contents($checkpointFiles[0]);
        self::assertIsString($checkpointBody);
        self::assertStringContainsString('Equals-form values are parsed instead of disappearing.', $checkpointBody);
        $checkpointCount = count($session->checkpoints);

        self::assertSame(1, $this->invoke([
            'checkpoint', $id,
            '--title=must not be written',
            '--unknown=value',
            '--root=' . $this->root,
        ]));
        self::assertCount($checkpointCount, $store->load($this->root, $id)->checkpoints);
    }

    public function testPublicCliDefaultsToCompactSessionRoot(): void
    {
        $projectRoot = $this->root . '/project';
        mkdir($projectRoot, 0777, true);
        $previousCwd = getcwd();
        self::assertIsString($previousCwd);
        self::assertTrue(chdir($projectRoot));

        try {
            self::assertSame(0, $this->invoke(['start', '--task', 'task.default', '--by', 'lars']));
            self::assertNotEmpty(glob($projectRoot . '/.agent-loop/sessions/*/session.json'));
            self::assertDirectoryDoesNotExist($projectRoot . '/session_plan');
        } finally {
            self::assertTrue(chdir($previousCwd));
        }
    }

    public function testDurableAuthorityCommandsAreNotCompatibilitySurfaces(): void
    {
        self::assertSame(1, $this->invoke(['brief', 'help']));
        self::assertSame(1, $this->invoke(['learning', 'help']));
    }

    public function testValidationObservationUsesContractRevision(): void
    {
        self::assertSame(0, $this->invoke(['start', '--task', 'TASK-1', '--slug', 'validation', '--root', $this->root]));
        $id = $this->firstSessionId();

        self::assertSame(0, $this->invoke([
            'validation', 'record', $id,
            '--contract-revision', '3',
            '--command', 'vendor/bin/phpunit',
            '--status', 'passed',
            '--exit-code', '0',
            '--by', 'lars',
            '--root', $this->root,
        ]));

        $path = (new SessionStore())->pathFor($this->root, $id) . '/validation-evidence.jsonl';
        $record = json_decode(trim((string) file_get_contents($path)), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('2.0', $record['schema_version']);
        self::assertSame(3, $record['contract_revision']);
        self::assertArrayNotHasKey('work_brief_revision', $record);
    }

    public function testOldBriefRevisionOptionIsRejectedRatherThanGuessed(): void
    {
        self::assertSame(0, $this->invoke(['start', '--task', 'TASK-1', '--slug', 'legacy-validation', '--root', $this->root]));
        $id = $this->firstSessionId();

        self::assertSame(1, $this->invoke([
            'validation', 'record', $id,
            '--brief-revision', '1',
            '--command', 'vendor/bin/phpunit',
            '--status', 'passed',
            '--exit-code', '0',
            '--root', $this->root,
        ]));
    }

    public function testEphemeralFlagSurvivesWorkingMemoryReload(): void
    {
        self::assertSame(0, $this->invoke(['start', '--task', 'EXP-1', '--root', $this->root, '--ephemeral']));
        $store = new SessionStore();
        $session = $store->load($this->root, $this->firstSessionId());
        self::assertTrue($session->ephemeral);
        self::assertTrue($store->setStatus($session, SessionStatus::DROPPED)->ephemeral);
    }

    public function testPruneRejectsUnknownOptionsAndStatusesInsteadOfChangingScope(): void
    {
        self::assertSame(1, $this->invoke([
            'prune', '--root', $this->root, '--totally-bogus-option', 'xyz', '--dry-run',
        ]));
        self::assertSame(1, $this->invoke([
            'prune', '--root', $this->root, '--status', 'activ', '--dry-run',
        ]));
        self::assertSame(1, $this->invoke([
            'prune', '--root', $this->root, '--status', 'done,activ', '--dry-run',
        ]));
    }

    public function testCloseRecordsTheReasonWorkingMemoryWasRetired(): void
    {
        self::assertSame(0, $this->invoke(['start', '--task', 'TASK-1', '--slug', 'retired', '--root', $this->root]));
        $id = $this->firstSessionId();

        ob_start();
        self::assertSame(0, $this->invoke([
            'close', $id,
            '--status', 'dropped',
            '--reason', 'superseded by approved Contract revision 2',
            '--root', $this->root,
        ]));
        $output = (string) ob_get_clean();

        self::assertStringContainsString('superseded by approved Contract revision 2', $output);
        $session = (new SessionStore())->load($this->root, $id);
        self::assertSame(SessionStatus::DROPPED, $session->status);
        self::assertSame('superseded by approved Contract revision 2', $session->closedReason);
    }

    public function testCloseRefusesToReopenOrRelabelARetiredSession(): void
    {
        self::assertSame(0, $this->invoke(['start', '--task', 'TASK-1', '--slug', 'terminal', '--root', $this->root]));
        $id = $this->firstSessionId();

        ob_start();
        self::assertSame(0, $this->invoke(['close', $id, '--status', 'done', '--root', $this->root]));
        self::assertSame(1, $this->invoke(['close', $id, '--status', 'dropped', '--root', $this->root]));
        ob_end_clean();

        self::assertSame(SessionStatus::DONE, (new SessionStore())->load($this->root, $id)->status);
    }

    public function testReopenBringsADoneSessionBackToActive(): void
    {
        self::assertSame(0, $this->invoke(['start', '--task', 'TASK-1', '--slug', 'resumed', '--root', $this->root]));
        $id = $this->firstSessionId();

        ob_start();
        self::assertSame(0, $this->invoke(['close', $id, '--status', 'done', '--root', $this->root]));
        self::assertSame(0, $this->invoke(['reopen', $id, '--reason', 'follow-up change after finish', '--root', $this->root]));
        ob_end_clean();

        self::assertSame(SessionStatus::ACTIVE, (new SessionStore())->load($this->root, $id)->status);
    }

    public function testReopenRequiresAReason(): void
    {
        self::assertSame(0, $this->invoke(['start', '--task', 'TASK-1', '--slug', 'noreason', '--root', $this->root]));
        $id = $this->firstSessionId();

        ob_start();
        self::assertSame(0, $this->invoke(['close', $id, '--status', 'done', '--root', $this->root]));
        self::assertSame(1, $this->invoke(['reopen', $id, '--root', $this->root]));
        ob_end_clean();

        self::assertSame(SessionStatus::DONE, (new SessionStore())->load($this->root, $id)->status);
    }

    public function testListCanBeScopedToOneTask(): void
    {
        self::assertSame(0, $this->invoke(['start', '--task', 'TASK-1', '--slug', 'one', '--root', $this->root]));
        self::assertSame(0, $this->invoke(['start', '--task', 'TASK-2', '--slug', 'two', '--root', $this->root]));

        ob_start();
        self::assertSame(0, $this->invoke(['list', '--task', 'TASK-2', '--root', $this->root]));
        $output = (string) ob_get_clean();

        self::assertStringContainsString('task=TASK-2', $output);
        self::assertStringNotContainsString('task=TASK-1', $output);
    }

    /**
     * A PHP host embedding this CLI must be able to capture everything it
     * prints. Writing to the `STDOUT` constant escapes host output buffering
     * and corrupts a structured host response that is being assembled around
     * the call.
     */
    public function testEmbeddingHostCanCaptureAllCliOutput(): void
    {
        ob_start();
        $exit = $this->invoke(['start', '--task', 'TASK-1', '--slug', 'captured', '--root', $this->root]);
        $captured = (string) ob_get_clean();

        self::assertSame(0, $exit);
        self::assertStringContainsString('Started session:', $captured);
    }

    public function testEmbeddingHostCanRedirectCliOutputToItsOwnStream(): void
    {
        $out = fopen('php://memory', 'w+b');
        $err = fopen('php://memory', 'w+b');
        self::assertIsResource($out);
        self::assertIsResource($err);

        $cli = new Cli(null, null, $out, $err);
        self::assertSame(0, $cli->run(['agent-session', 'start', '--task', 'TASK-1', '--slug', 'piped', '--root', $this->root]));
        self::assertSame(1, $cli->run(['agent-session', 'show', 'no-such-session', '--root', $this->root]));

        rewind($out);
        rewind($err);
        self::assertStringContainsString('Started session:', (string) stream_get_contents($out));
        self::assertStringContainsString('Session not found: no-such-session', (string) stream_get_contents($err));
    }

    public function testHandoffRendersAResumePacket(): void
    {
        self::assertSame(0, $this->invoke(['start', '--task', 'TASK-1', '--slug', 'handoff', '--root', $this->root]));
        $id = $this->firstSessionId();
        self::assertSame(0, $this->invoke([
            'checkpoint', $id, '--title', 'Implementation', '--body', 'Selector moved into the store.', '--root', $this->root,
        ]));

        ob_start();
        self::assertSame(0, $this->invoke(['handoff', $id, '--root', $this->root]));
        $markdown = (string) ob_get_clean();

        self::assertStringContainsString('# Session handoff: ' . $id, $markdown);
        self::assertStringContainsString('Selector moved into the store.', $markdown);

        ob_start();
        self::assertSame(0, $this->invoke(['handoff', $id, '--format', 'json', '--root', $this->root]));
        $packet = json_decode((string) ob_get_clean(), true, 512, JSON_THROW_ON_ERROR);

        self::assertIsArray($packet);
        self::assertSame('TASK-1', $packet['task_id']);
        self::assertTrue($packet['resumable']);
    }

    public function testHandoffRejectsAnUnknownFormat(): void
    {
        self::assertSame(0, $this->invoke(['start', '--task', 'TASK-1', '--slug', 'format', '--root', $this->root]));

        ob_start();
        self::assertSame(1, $this->invoke(['handoff', $this->firstSessionId(), '--format', 'yaml', '--root', $this->root]));
        ob_end_clean();
    }

    /** @param list<string> $args */
    private function invoke(array $args): int
    {
        return (new Cli())->run(['agent-session', ...$args]);
    }

    /** @param list<string> $args */
    private function printed(array $args): string
    {
        ob_start();
        try {
            $exit = $this->invoke($args);
        } finally {
            $output = (string) ob_get_clean();
        }
        self::assertSame(0, $exit);

        return $output;
    }

    /**
     * @param list<string> $args
     * @return array{int, string}
     */
    private function runBinary(array $args): array
    {
        $command = implode(' ', array_map('escapeshellarg', [PHP_BINARY, dirname(__DIR__) . '/bin/agent-session', ...$args]));
        exec($command . ' 2>&1', $lines, $exit);

        return [$exit, implode("\n", $lines)];
    }

    private function firstSessionId(): string
    {
        return basename((string) (glob($this->root . '/*', GLOB_ONLYDIR)[0] ?? ''));
    }

    private function removeDirectory(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $full = $path . '/' . $entry;
            is_dir($full) ? $this->removeDirectory($full) : unlink($full);
        }
        rmdir($path);
    }
}
