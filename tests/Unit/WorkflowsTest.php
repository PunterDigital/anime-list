<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Card 7126: what our GitHub workflows run, and with which rights.
 */
class WorkflowsTest extends TestCase
{
    private const FOLDER = __DIR__.'/../../.github/workflows/';

    /**
     * @return array<string, array{string}>
     */
    public static function workflows(): array
    {
        $names = array_map(basename(...), glob(self::FOLDER.'*.y*ml') ?: []);

        return array_combine($names, array_map(fn (string $name) => [$name], $names));
    }

    #[DataProvider('workflows')]
    public function test_every_action_is_pinned_to_a_commit_with_its_version(string $name): void
    {
        preg_match_all('/^\s*(?:- )?uses:\s*(.+)$/m', (string) file_get_contents(self::FOLDER.$name), $uses);

        $this->assertNotEmpty($uses[1]);
        foreach ($uses[1] as $action) {
            $this->assertMatchesRegularExpression('/^[\w.\/-]+@[0-9a-f]{40} # v?\d+\.\d+\.\d+$/', $action);
        }
    }

    #[DataProvider('workflows')]
    public function test_rights_are_declared_and_values_reach_scripts_through_env(string $name): void
    {
        $workflow = Yaml::parseFile(self::FOLDER.$name);

        foreach ($workflow['jobs'] as $job) {
            $this->assertTrue(isset($workflow['permissions']) || isset($job['permissions']), 'No permissions block');

            foreach ($job['steps'] as $step) {
                $this->assertStringNotContainsString('${{', $step['run'] ?? '');

                if (str_starts_with($step['uses'] ?? '', 'actions/checkout@')) {
                    $this->assertFalse($step['with']['persist-credentials'] ?? true, 'The checkout keeps its token');
                }

                if (($job['permissions']['contents'] ?? null) === 'write' && isset($step['uses'])) {
                    $this->assertStringStartsWith('actions/', $step['uses'], 'Outside code with a write token');
                }
            }
        }
    }

    /** Card 7124: a package must not run its own code on install, and nothing that runs packages can write. */
    #[DataProvider('workflows')]
    public function test_packages_are_installed_without_scripts_and_away_from_write_rights(string $name): void
    {
        foreach (Yaml::parseFile(self::FOLDER.$name)['jobs'] as $job) {
            $script = implode("\n", array_column($job['steps'], 'run'));

            $this->assertDoesNotMatchRegularExpression('/npm (ci|install|i)\b(?! --ignore-scripts)/', $script);
            if (in_array('write', $job['permissions'] ?? [], true)) {
                $this->assertDoesNotMatchRegularExpression('/\b(npm|npx|composer|php)\b/', $script);
            }
        }
    }

    /** Card 7124: updates wait a week, in every place that looks for them. */
    public function test_updates_wait_seven_days(): void
    {
        $root = __DIR__.'/../../';

        foreach (Yaml::parseFile($root.'.github/dependabot.yml')['updates'] as $update) {
            $this->assertSame(7, $update['cooldown']['default-days'] ?? null, $update['package-ecosystem']);
        }
        foreach (['.npmrc', 'chrome-extension/.npmrc'] as $file) {
            $this->assertSame(['ignore-scripts=true', 'min-release-age=7'], array_values(preg_grep('/^;/', file($root.$file, FILE_IGNORE_NEW_LINES), PREG_GREP_INVERT)));
        }
        $this->assertSame('7 days', json_decode(file_get_contents($root.'composer.json'), true)['config']['policy']['cooldown']['period']);
    }

    /** zip and unzip take the value of these as options, so the archive ends up somewhere else. */
    #[DataProvider('workflows')]
    public function test_no_variable_has_a_name_that_zip_reads_as_options(string $name): void
    {
        $workflow = Yaml::parseFile(self::FOLDER.$name);
        $names = array_keys($workflow['env'] ?? []);

        foreach ($workflow['jobs'] as $job) {
            $names = [...$names, ...array_keys($job['env'] ?? [])];

            foreach ($job['steps'] as $step) {
                $names = [...$names, ...array_keys($step['env'] ?? [])];
            }
        }

        $this->assertSame([], array_intersect($names, ['ZIP', 'ZIPOPT', 'UNZIP', 'UNZIPOPT', 'ZIPINFO']));
    }
}
