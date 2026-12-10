<?php

declare(strict_types=1);

require_once "../vendor/autoload.php";

use FastRoute\RouteCollector;
use Laminas\Diactoros\ResponseFactory;
use Laminas\Diactoros\ServerRequestFactory;
use Laminas\HttpHandlerRunner\Emitter\SapiEmitter;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use WoohooLabs\Harmony\Dispatcher;
use WoohooLabs\Harmony\Examples\Controller\GetBookAction;
use WoohooLabs\Harmony\Examples\Controller\UserController;
use WoohooLabs\Harmony\Examples\Middleware\ExceptionHandlerMiddleware;
use WoohooLabs\Harmony\Harmony;
use WoohooLabs\Harmony\Middleware\FastRouteMiddleware;
use WoohooLabs\Harmony\Middleware\LaminasEmitterMiddleware;

use function FastRoute\simpleDispatcher;

// Initializing the router
$router = simpleDispatcher(static function (RouteCollector $r): void {
    $r->addRoute("GET", "/me", static function (ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $response->getBody()->write("Hello, World!");

        return $response;
    });

    $r->addRoute("GET", "/users/{id}", [UserController::class, "getUser"]);
    $r->addRoute("GET", "/books/{id}", GetBookAction::class);
});

$responseFactory = new ResponseFactory();
$harmony = (new Harmony(new Dispatcher($responseFactory)))
    ->withMiddleware(new LaminasEmitterMiddleware(new SapiEmitter()))
    ->withMiddleware(new ExceptionHandlerMiddleware($responseFactory))
    ->withMiddleware(new FastRouteMiddleware($router));

$harmony->handle(ServerRequestFactory::fromGlobals());
