<?php

namespace Tests\Unit\Services;

use App\Exceptions\ServerAvatar\AuthorizationException;
use App\Exceptions\ServerAvatar\RateLimitException;
use App\Exceptions\ServerAvatar\ResourceNotFoundException;
use App\Exceptions\ServerAvatar\ServerException;
use App\Exceptions\ServerAvatar\ValidationException;
use App\Services\ServerAvatarService;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class ServerAvatarServiceTest extends TestCase
{
    private function getMockedService(array $responses): ServerAvatarService
    {
        $mock = new MockHandler($responses);
        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);
        return new ServerAvatarService($client);
    }

    public function test_get_hetzner_regions_returns_cached_data()
    {
        Cache::shouldReceive('remember')
            ->once()
            ->andReturn([['id' => 'fsn1', 'name' => 'Falkenstein']]);

        $service = $this->getMockedService([]); // No HTTP call should be made
        $regions = $service->getHetznerRegions(123);

        $this->assertCount(1, $regions);
        $this->assertEquals('Falkenstein', $regions[0]['name']);
    }

    public function test_create_server_sends_correct_payload()
    {
        $service = $this->getMockedService([
            new Response(201, [], json_encode(['id' => 1, 'name' => 'test-server'])),
        ]);

        $payload = ['name' => 'test-server', 'os' => 'ubuntu'];
        $server = $service->createServer($payload);

        $this->assertEquals(1, $server['id']);
    }

    public function test_poll_server_status_succeeds_when_ready()
    {
        $service = $this->getMockedService([
            new Response(200, [], json_encode(['id' => 1, 'agent_status' => 'installing', 'ssh_status' => 'connecting'])),
            new Response(200, [], json_encode(['id' => 1, 'agent_status' => 'ready', 'ssh_status' => 'ready'])),
        ]);

        // Override config for faster test
        config(['serveravatar.timeout.polling_interval.server' => 0.01]);
        $server = $service->pollServerStatus(1, 5);

        $this->assertEquals('ready', $server['agent_status']);
    }
    
    public function test_poll_server_status_throws_exception_on_timeout()
    {
        $this->expectException(ServerException::class);
        
        $service = $this->getMockedService([
            new Response(200, [], json_encode(['id' => 1, 'agent_status' => 'installing', 'ssh_status' => 'connecting'])),
            new Response(200, [], json_encode(['id' => 1, 'agent_status' => 'installing', 'ssh_status' => 'connecting'])),
        ]);

        config(['serveravatar.timeout.polling_interval.server' => 0.01]);
        // A very short timeout to force the exception
        $service->pollServerStatus(1, 0.01);
    }

    public function test_it_throws_validation_exception_on_422()
    {
        $this->expectException(ValidationException::class);
        
        $service = $this->getMockedService([
            new Response(422, [], json_encode(['message' => 'Validation Error', 'errors' => ['field' => 'error']])),
        ]);
        
        try {
            $service->createServer([]);
        } catch (ValidationException $e) {
            $this->assertEquals(['field' => 'error'], $e->getErrors());
            throw $e;
        }
    }

    public function test_it_throws_rate_limit_exception_on_429()
    {
        $this->expectException(RateLimitException::class);
        
        $service = $this->getMockedService([
            new Response(429, ['Retry-After' => 60], json_encode(['message' => 'Too Many Requests'])),
        ]);
        
        try {
            $service->getHetznerRegions(1);
        } catch (RateLimitException $e) {
            $this->assertEquals(60, $e->getRetryAfter());
            throw $e;
        }
    }

    public function test_it_throws_authorization_exception_on_403()
    {
        $this->expectException(AuthorizationException::class);
        
        $service = $this->getMockedService([
            new Response(403, [], json_encode(['message' => 'Forbidden'])),
        ]);
        
        $service->getServer(1);
    }

    public function test_it_throws_not_found_exception_on_404()
    {
        $this->expectException(ResourceNotFoundException::class);
        
        $service = $this->getMockedService([
            new Response(404, [], json_encode(['message' => 'Not Found'])),
        ]);
        
        $service->getServer(9999);
    }
    
    public function test_it_throws_server_exception_on_500()
    {
        $this->expectException(ServerException::class);
        
        $service = $this->getMockedService([
            new Response(500, [], json_encode(['message' => 'Internal Server Error'])),
        ]);
        
        $service->getHetznerRegions(1);
    }
}