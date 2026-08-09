<?php

namespace App\Support;

use App\Models\Portal\PortalAccount;
use Illuminate\Support\Collection;

/**
 * The student a portal request is allowed to read, resolved once per request by
 * EnsurePortalScope. Portal controllers take the student id from here and never from the request,
 * so there is no parameter anywhere in the portal that can widen access.
 *
 * Deliberately mirrors BranchContext: one scoped singleton, set by middleware, read everywhere.
 */
class PortalContext
{
    private ?PortalAccount $account = null;

    /** @var Collection<int, PortalAccount> */
    private Collection $accounts;

    public function __construct()
    {
        $this->accounts = collect();
    }

    /** @param  Collection<int, PortalAccount>  $accounts */
    public function set(PortalAccount $account, Collection $accounts): void
    {
        $this->account = $account;
        $this->accounts = $accounts;
    }

    public function account(): ?PortalAccount
    {
        return $this->account;
    }

    /** Every student this login may switch between — a guardian with two children has two. */
    public function accounts(): Collection
    {
        return $this->accounts;
    }

    public function studentId(): int
    {
        if ($this->account === null) {
            abort(403, 'This account is not linked to a student.');
        }

        return $this->account->student_id;
    }
}
