<?php

declare(strict_types=1);

namespace WoohooLabs\Harmony\Examples\Middleware;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;
use WoohooLabs\Harmony\Exception\MethodNotAllowed;
use WoohooLabs\Harmony\Exception\RouteNotFound;

use function implode;

final readonly class ExceptionHandlerMiddleware implements MiddlewareInterface
{
    public function __construct(
        private ResponseFactoryInterface $responseFactory
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        try {
            return $handler->handle($request);
        } catch (RouteNotFound) {
            return $this->error(404, "Page not found");
        } catch (MethodNotAllowed $exception) {
            return $this->error(405, "Method not allowed")
                ->withHeader("Allow", implode(", ", $exception->getAllowedMethods()));
        } catch (Throwable) {
            return $this->error(500, "Internal server error");
        }
    }

    private function error(int $status, string $message): ResponseInterface
    {
        $response = $this->responseFactory->createResponse($status);
        $body = $response->getBody();
        $body->write("<h1>Error $status</h1><p>$message</p>");
        $body->rewind();

        return $response;
    }
}
