<?php
declare(strict_types=1);

namespace Tds\Ext\FreelancerPool\Tests;

use DI\Container;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Tds\Ext\FreelancerPool\FreelancerPoolModule;
use Tds\Frontend\Contract\UserContext;

/** Route, permission and validation coverage without a database: every tested path stops before the repository. */
final class FreelancerPoolModuleTest extends TestCase
{
    /** @param string[] $perms */
    private function call(string $method, string $path, array $body = [], bool $auth = false, array $perms = []): ResponseInterface
    {
        $user = $this->createMock(UserContext::class);
        $user->method('isAuthenticated')->willReturn($auth);
        $user->method('has')->willReturnCallback(static fn (string $p): bool => in_array($p, $perms, true));
        $container = new Container();
        $container->set(UserContext::class, $user);
        $app = AppFactory::create(null, $container);
        $app->addBodyParsingMiddleware();
        $app->addRoutingMiddleware();
        (new FreelancerPoolModule())->register($app);

        $request = (new ServerRequestFactory())->createServerRequest($method, $path);
        return $app->handle($body === [] ? $request : $request->withParsedBody($body));
    }

    public function testTheSignUpIsPublicAndRejectsAnInvalidBodyWithTheField(): void
    {
        $res = $this->call('POST', '/freelancer-pool', ['name' => 'Erika', 'email' => 'nope', 'skills' => 'PHP', 'consent' => true]);

        self::assertSame(422, $res->getStatusCode());
        self::assertSame('email', json_decode((string) $res->getBody(), true)['field']);
    }

    public function testASignUpWithoutConsentIsRejected(): void
    {
        $res = $this->call('POST', '/freelancer-pool', ['name' => 'Erika', 'email' => 'e@example.org', 'skills' => 'PHP']);

        self::assertSame('consent', json_decode((string) $res->getBody(), true)['field']);
    }

    public function testAFilledHoneypotIsAcceptedWithoutStoring(): void
    {
        self::assertSame(202, $this->call('POST', '/freelancer-pool', ['website' => 'http://spam.example'])->getStatusCode());
    }

    public function testTheListNeedsReadPermission(): void
    {
        self::assertSame(401, $this->call('GET', '/freelancer-pool/entries')->getStatusCode());
        self::assertSame(403, $this->call('GET', '/freelancer-pool/entries', auth: true)->getStatusCode());
        self::assertSame(403, $this->call('GET', '/freelancer-pool/summary', auth: true)->getStatusCode());
    }

    public function testChangesNeedWritePermission(): void
    {
        $read = ['freelancer-pool:read'];
        self::assertSame(403, $this->call('PATCH', '/freelancer-pool/entries/1', ['status' => 'contacted'], true, $read)->getStatusCode());
        self::assertSame(403, $this->call('DELETE', '/freelancer-pool/entries/1', auth: true, perms: $read)->getStatusCode());
    }

    public function testUnknownStatusesAreRejectedBeforeTheDatabase(): void
    {
        $all = ['freelancer-pool:read', 'freelancer-pool:write'];
        self::assertSame(422, $this->call('GET', '/freelancer-pool/entries?status=done', auth: true, perms: $all)->getStatusCode());
        self::assertSame(422, $this->call('PATCH', '/freelancer-pool/entries/1', ['status' => 'done'], true, $all)->getStatusCode());
    }
}
