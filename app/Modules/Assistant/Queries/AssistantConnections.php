<?php

namespace App\Modules\Assistant\Queries;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Laravel\Passport\Passport;
use Laravel\Passport\Token;

/**
 * The connected Claudes of a user: every client with access that still
 * works or can be renewed, the last used first.
 */
class AssistantConnections
{
    /**
     * @return list<array{id: string, name: string, connectedAt: string|null, renewedAt: string|null}>
     */
    public function handle(User $user): array
    {
        return array_values(Passport::token()->newQuery()
            ->with('client')
            ->whereHas('client')
            ->where('user_id', $user->id)
            ->where('revoked', false)
            ->where(fn (Builder $query): Builder => $query
                ->where('expires_at', '>', now())
                ->orWhereIn('id', Passport::refreshToken()->newQuery()
                    ->select('access_token_id')
                    ->where('revoked', false)
                    ->where('expires_at', '>', now())))
            ->latest('created_at')
            ->get()
            ->unique('client_id')
            ->map(fn (Token $token): array => [
                'id' => (string) $token->client?->getKey(),
                'name' => $token->client->name ?? 'Claude',
                'connectedAt' => $this->createdAt($token->client),
                'renewedAt' => $this->createdAt($token),
            ])
            ->all());
    }

    private function createdAt(?Model $record): ?string
    {
        $date = $record?->getAttribute('created_at');

        return $date instanceof CarbonInterface ? $date->toIso8601String() : null;
    }
}
