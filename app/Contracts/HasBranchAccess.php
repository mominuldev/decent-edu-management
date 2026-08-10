<?php

namespace App\Contracts;

use App\Models\Branch;

/**
 * What EnsureBranchContext needs to know about whoever is signed in, so it does not have to care
 * whether that is a member of staff or a parent.
 *
 * Staff reach many branches through the branch_user pivot; a portal login reaches exactly the one
 * on its own row. Both answer the same two questions, so the middleware asks them and nothing else.
 */
interface HasBranchAccess
{
    /** The branch to land on when the request names none. */
    public function defaultBranch(): ?Branch;

    /** Whether this account may act in the given branch at all. Never assume — always ask. */
    public function canAccessBranch(int $branchId): bool;
}
