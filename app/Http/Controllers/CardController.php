<?php

namespace App\Http\Controllers;

use App\Models\Card;
use App\Models\Personnel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Module 4: link a card's factory UID to a person. Nothing is written to the card. */
class CardController extends Controller
{
    public function create(Personnel $personnel)
    {
        $print = $personnel->unregisteredPrint();

        return view('cards.register', [
            'person' => $personnel,
            'activeCard' => $personnel->activeCard,
            'print' => $print,
            'validUntil' => $print?->valid_until ?? today()->addYears(IdCardController::VALIDITY_YEARS),
            'bridgeUrl' => config('services.reader_bridge.url'),
        ]);
    }

    public function store(Request $request, Personnel $personnel)
    {
        $request->validate([
            'uid' => ['required', 'string', 'max:64'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:today'],
        ], ['uid.required' => 'Tap the card on the reader or type its UID.']);

        $uid = Card::normalizeUid($request->input('uid'));
        if (! $uid) {
            throw ValidationException::withMessages(['uid' => 'That is not a valid card UID. Tap the card again.']);
        }

        DB::transaction(function () use ($request, $personnel, $uid) {
            $existing = Card::with('personnel')->where('uid', $uid)->first();
            if ($existing) {
                $owner = $existing->personnel;
                throw ValidationException::withMessages(['uid' => $existing->personnel_id === $personnel->id && $existing->status === 'active'
                    ? 'This card is already registered to this person.'
                    : "This card ({$existing->displayUid()}) is already in the system: {$existing->status}, registered to {$owner->rank} {$owner->fullName()} ({$owner->service_number}). Use a new card."]);
            }

            $current = $personnel->activeCard()->lockForUpdate()->first();
            if ($current && ! $request->boolean('replace')) {
                throw ValidationException::withMessages(['replace' => "This person already has an active card ({$current->displayUid()}). Tick \"Replace\" to revoke it and register the new one."]);
            }
            $current?->update(['status' => 'revoked', 'revoked_at' => now(), 'revoke_reason' => 'Replaced by card '.$uid]);

            // The card being tapped is the one just printed: link it and take its expiry date.
            $print = $personnel->unregisteredPrint();

            Card::create([
                'uid' => $uid,
                'personnel_id' => $personnel->id,
                'status' => 'active',
                'registered_by' => $request->user()->id,
                'issue_no' => (int) $personnel->cards()->max('issue_no') + 1,
                'card_print_id' => $print?->id,
                'valid_until' => $request->input('valid_until')
                    ?? $print?->valid_until
                    ?? today()->addYears(IdCardController::VALIDITY_YEARS),
            ]);
        });

        return redirect()->route('personnel.show', $personnel)->with('status', 'Card '.implode(' ', str_split($uid, 2)).' registered.');
    }

    /** Records that the card was handed to its holder. */
    public function release(Request $request, Card $card)
    {
        abort_if($card->status !== 'active' || $card->released_at, 422, 'Only an active card that was not released yet can be released.');

        $card->update(['released_at' => now(), 'released_by' => $request->user()->id]);

        return back()->with('status', 'Card '.$card->displayUid().' marked as released to the holder.');
    }

    /** A revoked card stops working everywhere at once. Its UID can never be registered again. */
    public function revoke(Request $request, Card $card)
    {
        $data = $request->validate(['revoke_reason' => ['required', 'string', 'max:200']]);
        abort_if($card->status !== 'active', 422, 'This card is already revoked.');

        $card->update(['status' => 'revoked', 'revoked_at' => now(), 'revoke_reason' => $data['revoke_reason']]);

        return back()->with('status', 'Card '.$card->displayUid().' revoked.');
    }
}
