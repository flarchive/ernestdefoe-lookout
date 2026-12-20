<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Http;

use Illuminate\Database\QueryException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;

/**
 * Fail soft: if Lookout's own database can't be reached, Lookout's API answers 503
 * "temporarily unavailable" instead of a 500, and its pages say so. The rest of the forum never
 * touches that database, so it keeps working.
 */
class LookoutUnavailable implements MiddlewareInterface
{
    public function __construct(private readonly LoggerInterface $log)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (! str_contains($request->getUri()->getPath(), '/lookout-')) {
            return $handler->handle($request);
        }

        try {
            return $handler->handle($request);
        } catch (QueryException|\PDOException $e) {
            $this->log->warning('lookout: database unavailable', ['exception' => $e]);

            return new JsonResponse(['errors' => [['status' => '503', 'code' => 'lookout_unavailable', 'detail' => 'Lookout is temporarily unavailable.']]], 503);
        }
    }
}
