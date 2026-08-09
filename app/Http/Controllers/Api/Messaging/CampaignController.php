<?php

namespace App\Http\Controllers\Api\Messaging;

use App\Http\Controllers\Controller;
use App\Models\Messaging\Campaign;
use App\Models\Messaging\Contact;
use App\Models\Messaging\SmsBalance;
use App\Models\Messaging\SmsBatch;
use App\Models\Messaging\SmsMessage;
use App\Support\ApiResponse;
use App\Support\BranchContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Bulk marketing sends, separate from transactional SMS.
 *
 * The audience is resolved fresh at send time rather than frozen when the campaign is drafted,
 * so a contact added this morning is included and one removed yesterday is not.
 */
class CampaignController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Campaign::query();

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $campaigns = $query->orderByDesc('id')->get();

        return ApiResponse::success(
            $campaigns->map(fn (Campaign $c) => $this->transform($c)),
            'Campaigns retrieved.',
        );
    }

    public function store(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $data = $request->validate($this->rules());

        $campaign = Campaign::create($data + [
            'branch_id' => $branchId,
            'status' => 'draft',
            'created_by' => auth()->id(),
        ]);

        return ApiResponse::success($this->transform($campaign), 'Campaign saved.', status: 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $campaign = Campaign::findOrFail($id);
        abort_unless($campaign->isEditable(), 422, 'A campaign that has been sent can no longer be edited.');

        $campaign->update($request->validate($this->rules(partial: true)));

        return ApiResponse::success($this->transform($campaign), 'Campaign updated.');
    }

    public function destroy(int $id): JsonResponse
    {
        $campaign = Campaign::findOrFail($id);
        abort_unless($campaign->isEditable(), 422, 'A campaign that has been sent cannot be deleted.');

        $campaign->delete();

        return ApiResponse::success(null, 'Campaign removed.');
    }

    /** How many people this would reach and what it would cost, before committing. */
    public function estimate(int $id): JsonResponse
    {
        $campaign = Campaign::findOrFail($id);
        $recipients = $this->audience($campaign);
        $cost = round($recipients->count() * $this->unitCost(), 2);

        return ApiResponse::success([
            'recipient_count' => $recipients->count(),
            'estimated_cost' => $cost,
            'balance' => (float) $this->balance()->balance,
            'affordable' => (float) $this->balance()->balance >= $cost,
        ], "{$recipients->count()} recipient(s), estimated cost {$cost}.");
    }

    /**
     * Send. Refused outright when the balance would not cover it — a campaign that stops
     * halfway through is worse than one that never started, because nobody can tell who
     * received it (roadmap risk K6).
     */
    public function send(int $id): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $campaign = Campaign::findOrFail($id);

        abort_unless($campaign->isEditable(), 422, 'This campaign has already been sent.');

        $recipients = $this->audience($campaign);
        abort_if($recipients->isEmpty(), 422, 'This campaign has no recipients.');

        $cost = round($recipients->count() * $this->unitCost(), 2);
        $balance = $this->balance();

        abort_if(
            (float) $balance->balance < $cost,
            422,
            "This campaign costs {$cost} but the SMS balance is {$balance->balance}. Top up before sending.",
        );

        DB::transaction(function () use ($campaign, $recipients, $cost, $branchId, $balance) {
            $batch = SmsBatch::create([
                'branch_id' => $branchId,
                'audience_type' => 'contact',
                'audience_filter' => ['campaign_id' => $campaign->id],
                'message' => $campaign->body,
                'status' => 'queued',
                'unit_cost' => $this->unitCost(),
                'total_cost' => $cost,
                'created_by' => auth()->id(),
            ]);

            foreach ($recipients as $recipient) {
                SmsMessage::create([
                    'branch_id' => $branchId,
                    'batch_id' => $batch->id,
                    'recipient_phone' => $recipient->phone,
                    'recipient_name' => $recipient->name,
                    // Personalisation is resolved per recipient, so each message is stored as
                    // it will actually be sent rather than as a template.
                    'message' => str_replace('{name}', (string) $recipient->name, $campaign->body),
                    'status' => 'queued',
                ]);
            }

            $balance->decrement('balance', $cost);

            $campaign->update([
                'status' => 'sent',
                'sent_at' => now(),
                'recipient_count' => $recipients->count(),
                'estimated_cost' => $cost,
                'sms_batch_id' => $batch->id,
            ]);
        });

        return ApiResponse::success(
            $this->transform($campaign->fresh()),
            "Campaign queued to {$recipients->count()} recipient(s).",
        );
    }

    /** @return Collection<int, Contact> */
    private function audience(Campaign $campaign)
    {
        $query = Contact::where('status', true)->whereNotNull('phone');

        if ($campaign->audience_type === 'type') {
            $type = $campaign->audience_filter['type'] ?? null;
            abort_if($type === null, 422, 'This campaign targets a contact type but none is set.');
            $query->where('type', $type);
        }

        if ($campaign->audience_type === 'custom') {
            $phones = $campaign->audience_filter['phones'] ?? [];
            abort_if($phones === [], 422, 'This campaign targets a custom list but no numbers are set.');
            $query->whereIn('phone', $phones);
        }

        // One message per number, even if the same phone appears on several contacts.
        return $query->get()->unique('phone')->values();
    }

    private function balance(): SmsBalance
    {
        return SmsBalance::firstOrCreate(
            ['branch_id' => app(BranchContext::class)->idOrFail()],
            ['balance' => 0],
        );
    }

    private function unitCost(): float
    {
        return (float) config('sms.unit_cost', 0.5);
    }

    private function rules(bool $partial = false): array
    {
        $req = $partial ? 'sometimes|required' : 'required';

        return [
            'name' => [$req, 'string', 'max:150'],
            'body' => [$req, 'string', 'max:1000'],
            'audience_type' => ['sometimes', Rule::in(['all', 'type', 'custom'])],
            'audience_filter' => ['nullable', 'array'],
            'audience_filter.type' => ['nullable', Rule::in(['student', 'guardian', 'employee', 'custom'])],
            'audience_filter.phones' => ['nullable', 'array'],
            'audience_filter.phones.*' => ['string', 'max:20'],
            'scheduled_at' => ['nullable', 'date'],
        ];
    }

    private function transform(Campaign $c): array
    {
        return [
            'id' => $c->id,
            'name' => $c->name,
            'body' => $c->body,
            'audience_type' => $c->audience_type,
            'audience_filter' => $c->audience_filter ?? [],
            'status' => $c->status,
            'recipient_count' => $c->recipient_count,
            'estimated_cost' => (float) $c->estimated_cost,
            'sent_at' => $c->sent_at?->toIso8601String(),
            'editable' => $c->isEditable(),
        ];
    }
}
