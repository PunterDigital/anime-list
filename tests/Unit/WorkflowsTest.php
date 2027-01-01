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
