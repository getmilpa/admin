<?php

/**
 * This file is part of Milpa Admin — the administration panel of the Milpa PHP framework.
 *
 * (c) Rodrigo Vicente - TeamX Agency — https://teamx.agency <hola@teamx.agency>
 *
 * @license Apache-2.0
 *
 * @link    https://github.com/getmilpa/admin
 */

declare(strict_types=1);

namespace Milpa\Admin\Tests;

use Milpa\Admin\AdminPlugin;
use Milpa\Admin\Http\CapabilityInstaller;
use Milpa\Admin\Http\FrameworkApplier;
use Milpa\Admin\Http\FrameworkCheck;
use Milpa\Admin\Http\LoopbackOnlyMiddleware;
use Milpa\Admin\Tests\Fixtures\PanelHost;
use Milpa\Command\Operation;
use Milpa\Command\OperationHttpPolicy;
use Milpa\Container\DIContainer;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class GovernedRoutesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        PanelHost::$root = sys_get_temp_dir() . '/panel-host-' . bin2hex(random_bytes(8));
        foreach (['Operations\\CapabilityOperations', 'Operations\\FrameworkOperations', 'Support\\Capabilities'] as $name) {
            self::assertTrue(class_alias(PanelHost::class, 'Milpa\\AppRuntime\\' . $name));
        }
    }

    public function testEachProviderMustPublishTheRequestedOperation(): void
    {
        PanelHost::$commands = [self::act('other:act'), self::act(FrameworkApplier::OPERATION)];
        $container = new DIContainer();
        $original = new \stdClass();
        $container->registerService(CapabilityInstaller::class, $original);
        $routes = (new AdminPlugin($container))->routes();

        self::assertSame(FrameworkApplier::ROUTE_NAME, $routes[0]->name);
        self::assertSame(FrameworkCheck::ROUTE_NAME, $routes[1]->name);
        self::assertSame($original, $container->get(CapabilityInstaller::class));
        $response = $container->get(FrameworkApplier::class)->handle(self::request($routes[0]->path));
        self::assertSame(501, $response->getStatusCode());
        self::assertDirectoryDoesNotExist(PanelHost::$root);
    }

    public function testEachWriteKeepsTheGatePolicyAndSharedConfirmationStore(): void
    {
        PanelHost::$commands = [
            self::act('other:act'),
            self::act(FrameworkApplier::OPERATION),
            self::act(CapabilityInstaller::OPERATION),
            self::act(FrameworkApplier::OPERATION, 'duplicate'),
        ];
        $policy = new class () implements OperationHttpPolicy {
            public array $judged = [];

            public function enforce(Operation $op, ServerRequestInterface $request): ?ResponseInterface
            {
                $this->judged[] = $op->name;

                return null;
            }
        };
        $container = new DIContainer();
        $container->registerService(OperationHttpPolicy::class, $policy);
        $routes = (new AdminPlugin($container))->routes();
        $path = PanelHost::$root . '/storage/confirm-tokens.json';

        try {
            foreach ([CapabilityInstaller::class, FrameworkApplier::class] as $index => $handler) {
                $route = $routes[$index];
                self::assertSame($handler::ROUTE_NAME, $route->name);
                self::assertSame('/milpa/admin/' . str_replace(':', '/', $handler::OPERATION), $route->path);
                self::assertSame([LoopbackOnlyMiddleware::class], $route->middleware);
                self::assertSame(['POST'], array_column($route->methods, 'value'));
                self::assertTrue($route->isBound());
                $request = self::request($route->path);
                $challenge = $container->get($handler)->handle($request);
                self::assertSame(428, $challenge->getStatusCode());
                $token = json_decode((string) $challenge->getBody(), true, flags: \JSON_THROW_ON_ERROR)['confirm_token'];
                self::assertFileExists($path);

                // Boot a second projector to prove the token is valid across requests.
                $next = new DIContainer();
                $next->registerService(OperationHttpPolicy::class, $policy);
                (new AdminPlugin($next))->routes();
                $confirmed = $next->get($handler)->handle(self::request($route->path)->withHeader('Confirm-Token', $token));
                self::assertSame(201, $confirmed->getStatusCode());
                self::assertSame(['ok' => true, 'source' => 'first'], json_decode((string) $confirmed->getBody(), true, flags: \JSON_THROW_ON_ERROR));
            }
            self::assertSame([CapabilityInstaller::OPERATION, CapabilityInstaller::OPERATION, FrameworkApplier::OPERATION, FrameworkApplier::OPERATION], $policy->judged);
        } finally {
            if (is_file($path)) {
                unlink($path);
                rmdir(dirname($path));
                rmdir(PanelHost::$root);
            }
        }
    }

    private static function request(string $path): ServerRequest
    {
        return (new ServerRequest('POST', $path, ['Content-Type' => 'application/json']))
            ->withBody((new Psr17Factory())->createStream('{}'));
    }

    private static function act(string $name, string $source = 'first'): Operation
    {
        return new Operation(
            name: $name,
            description: 'Scoped write',
            handler: static fn (array $input): array => ['ok' => true, 'source' => $source],
            scopes: [$name],
            surfaces: ['http'],
            mutating: true,
        );
    }
}
