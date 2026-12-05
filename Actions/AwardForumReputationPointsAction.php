<?php

declare(strict_types=1);

namespace Studeo\Forum\Actions;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Forum\Data\ForumReputationPointInput;
use Studeo\Forum\Events\ForumReputationAwarded;
use Studeo\Forum\Models\ForumReputationLedger;
use Studeo\Forum\Services\ForumReputationPolicyService;
use Studeo\Forum\Support\PublicAction;

#[PublicAction('Internal reputation ledger accounting invoked by authorized domain actions.')]
final class AwardForumReputationPointsAction
{
    public function __construct(
        private readonly ForumReputationPolicyService $policy,
        private readonly Dispatcher $events,
    ) {}

    /**
     * Award reputation points to a user enforcing daily cap and transition state rules.
     */
    public function __invoke(ForumReputationPointInput $data): ?ForumReputationLedger
    {
        return DB::transaction(fn (): ?ForumReputationLedger => $this->recordReputationTransition($data));
    }

    private function recordReputationTransition(ForumReputationPointInput $data): ?ForumReputationLedger
    {
        $effectivePoints = $this->policy->resolveEffectivePoints($data);

        if ($effectivePoints === 0) {
            return null;
        }

        $ledger = $this->persistLedgerEntry($data, $effectivePoints);
        $this->dispatchAwardedEvent($ledger);

        return $ledger;
    }

    private function persistLedgerEntry(ForumReputationPointInput $data, int $effectivePoints): ForumReputationLedger
    {
        return ForumReputationLedger::create([
            'user_id' => $data->user_id,
            'actor_id' => $data->actor_id,
            'points' => $effectivePoints,
            'action' => $data->action,
            'reference_type' => $data->reference_type,
            'reference_id' => $data->reference_id,
        ]);
    }

    private function dispatchAwardedEvent(ForumReputationLedger $ledger): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new ForumReputationAwarded(
            ledgerId: $ledger->id,
            userId: $ledger->user_id,
            actorId: $ledger->actor_id,
            points: $ledger->points,
            action: $ledger->action,
            referenceType: $ledger->reference_type,
            referenceId: $ledger->reference_id,
        )));
    }
}
