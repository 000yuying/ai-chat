<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Security\RedlineService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class GlobalRedlineMiddleware
{
    public function __construct(private readonly RedlineService $redlineService) {}

    public function handle(Request $request, Closure $next): Response
    {
        $text = $request->input('message', '');

        if ($text !== '' && $this->redlineService->check($text)) {
            return response()->json(['error' => 'Request blocked by content policy.'], 403);
        }

        return $next($request);
    }
}
