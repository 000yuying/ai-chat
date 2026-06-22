<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Project;
use App\Tenancy\ProjectContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetProjectContext
{
    public function __construct(private readonly ProjectContext $projectContext) {}

    public function handle(Request $request, Closure $next): Response
    {
        $project = $request->route('project');

        if (! $project instanceof Project) {
            $project = Project::findOrFail($project);
        }

        if (! $project->is_active) {
            return response()->json(['error' => 'Project is not active.'], 403);
        }

        $this->projectContext->setProject($project);

        return $next($request);
    }
}
