<?php

namespace App\Services;

use App\Models\Document;
use App\Models\User;
use App\Notifications\ReadConfirmationRequested;
use Illuminate\Support\Collection;

class ReadConfirmations
{
    /**
     * Tell everyone who still has to confirm the document's current version. A request can
     * cover a big team, so the emails go out after the response is sent.
     *
     * @param  Collection<int, User>|null  $only  Limit it to these people.
     * @return int How many people are being told.
     */
    public function notifyWaiting(Document $document, string $reason, ?User $requester = null, ?Collection $only = null): int
    {
        $people = $document->readersWaiting()
            ->when($only !== null, fn ($people) => $people->whereIn('id', $only->pluck('id')))
            ->values();

        if ($people->isNotEmpty()) {
            defer(function () use ($people, $document, $reason, $requester) {
                // One address that can't be reached shouldn't stop the rest.
                $people->each(fn (User $person) => rescue(fn () => $person->notify(new ReadConfirmationRequested($document, $reason, $requester))));
            });
        }

        return $people->count();
    }
}
