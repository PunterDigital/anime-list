<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/** Card 7128: the local Docker setup runs the images we chose, for this machine only. */
class DevSetupTest extends TestCase
{
    private const ROOT = __DIR__.'/../../';

    private const PINNED = '~^[\w./-]+:v?\d+\.\d+\.\d+[\w.-]*@sha256:[0-9a-f]{64}$~';

    public function test_images_are_pinned(): void
    {
        $services = Yaml::parseFile(self::ROOT.'docker-compose.yml')['services'];
        preg_match_all('/(?:^FROM |--from=)(\S+)/m', (string) file_get_contents(self::ROOT.'docker/Dockerfile'), $base);

        $images = [...array_filter(array_column($services, 'image')), ...$base[1]];
        $this->assertGreaterThan(6, count($images));
        foreach ($images as $image) {
            $this->assertMatchesRegularExpression(self::PINNED, $image);
        }
    }

    public function test_ports_are_open_to_this_machine_only(): void
    {
        foreach (Yaml::parseFile(self::ROOT.'docker-compose.yml')['services'] as $name => $service) {
            foreach ($service['ports'] ?? [] as $port) {
                $this->assertStringStartsWith('127.0.0.1:', $port, $name);
            }
        }

        $this->assertStringContainsString("host: process.env.VITE_HOST ?? 'localhost'", (string) file_get_contents(self::ROOT.'vite.config.ts'));
    }
}
