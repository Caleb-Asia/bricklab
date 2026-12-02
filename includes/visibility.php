<?php

/**
 * Determine whether a viewer may access a project under the three-state model.
 *
 * Public projects are available to everyone. Private projects are available
 * only to their owner. Unlisted projects are denied to everyone until
 * token-based direct-link authorization exists. A NULL visibility value uses the legacy is_public fallback
 * so rows remain compatible before visibility backfill is complete.
 *
 * @param array $project Project row containing user_id and visibility, with
 *                       legacy is_public available when visibility is NULL.
 */
function can_view_project(array $project, ?int $viewerUserId): bool
{
    $visibility = $project['visibility'] ?? null;
    $isShowcased = ($project['is_showcased'] ?? null) == 1;
    if ($visibility === 'unlisted') {
        return false;
    }
    if (
        $isShowcased
        && ($visibility === 'public' || ($visibility === null && ($project['is_public'] ?? null) == 1))
    ) {
        return true;
    }

    $isPrivate = !$isShowcased || $visibility === 'private'
        || ($visibility === 'public' && ($project['is_public'] ?? null) != 1)
        || ($visibility === null && ($project['is_public'] ?? null) != 1);

    return $isPrivate
        && $viewerUserId !== null
        && isset($project['user_id'])
        && (int) $project['user_id'] === $viewerUserId;
}

/** SQL predicate for private Builds, including legacy NULL rows. */
function project_is_private_sql(string $projectAlias = 'project'): string
{
    if (!preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/', $projectAlias)) {
        throw new InvalidArgumentException('Invalid SQL table alias.');
    }

    return "({$projectAlias}.is_showcased != 1 OR {$projectAlias}.visibility = 'private' OR ({$projectAlias}.visibility = 'public' AND COALESCE({$projectAlias}.is_public, 0) != 1) OR ({$projectAlias}.visibility IS NULL AND COALESCE({$projectAlias}.is_public, 0) != 1))";
}

/** SQL predicate for the public visibility state, including legacy NULL rows. */
function project_is_public_sql(string $projectAlias = 'project'): string
{
    if (!preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/', $projectAlias)) {
        throw new InvalidArgumentException('Invalid SQL table alias.');
    }

    return "({$projectAlias}.is_showcased = 1 AND ({$projectAlias}.visibility = 'public' OR ({$projectAlias}.visibility IS NULL AND {$projectAlias}.is_public = 1)))";
}

/** SQL predicate for public Builds or a Private Build owned by the bound viewer. */
function project_viewable_sql(string $projectAlias = 'project', string $viewerParameter = ':viewer_id'): string
{
    if (!preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/', $projectAlias)
        || !preg_match('/\A:[A-Za-z_][A-Za-z0-9_]*\z/', $viewerParameter)) {
        throw new InvalidArgumentException('Invalid SQL visibility reference.');
    }

    return '(' . project_is_public_sql($projectAlias)
        . ' OR (' . project_is_private_sql($projectAlias) . " AND {$projectAlias}.user_id = {$viewerParameter}))";
}

/**
 * Determine whether a viewer may access a Build Log and its parent Build.
 *
 * Build Log access follows the parent project's visibility. Unlisted token
 * authorization is deliberately not handled here yet; $providedToken is
 * reserved for that later extension.
 *
 * @param array       $buildLog      Build Log row (reserved for future rules).
 * @param array       $parentProject Parent project row.
 * @param int|null    $viewerUserId  Current viewer's user ID, if signed in.
 * @param string|null $providedToken Direct-link token, currently ignored.
 */
function can_view_build_log(
    array $buildLog,
    array $parentProject,
    ?int $viewerUserId,
    ?string $providedToken
): bool {
    return isset($buildLog['user_id'], $parentProject['user_id'])
        && (int) $buildLog['user_id'] === (int) $parentProject['user_id']
        && can_view_project($parentProject, $viewerUserId);
}
