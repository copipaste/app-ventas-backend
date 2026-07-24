<?php

namespace App\Models;

use App\Enums\LinkState;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class DigitalLink extends Model
{
    use HasFactory;

    public const RESERVATION_MINUTES = 30;

    protected $fillable = ['url', 'title', 'observation', 'state', 'created_by', 'sold_by', 'sold_at', 'reserved_by', 'reserved_at'];

    protected function casts(): array
    {
        return [
            'state' => LinkState::class,
            'sold_at' => 'datetime',
            'reserved_at' => 'datetime',
        ];
    }

    /** Código de cuenta autogenerado a partir del id — no se almacena en columna propia. */
    protected function code(): Attribute
    {
        return Attribute::make(
            get: fn () => sprintf('CTA-%05d', $this->id),
        );
    }

    /** withTrashed: si el creador ya fue eliminado, el enlace sigue mostrando quién lo creó. */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sold_by')->withTrashed();
    }

    public function reservedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reserved_by')->withTrashed();
    }

    public function sale(): HasOne
    {
        return $this->hasOne(Sale::class);
    }

    public function scopeAvailable(Builder $query): Builder
    {
        return $query->where('state', LinkState::Available);
    }

    /** Enlaces disponibles para un vendedor: libres, o reservados por él mismo. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $q) use ($user) {
            $q->where('state', LinkState::Available)
                ->orWhere(function (Builder $q2) use ($user) {
                    $q2->where('state', LinkState::Reserved)->where('reserved_by', $user->id);
                });
        });
    }

    public function isReservationExpired(): bool
    {
        return $this->state === LinkState::Reserved
            && (! $this->reserved_at || $this->reserved_at->lt(now()->subMinutes(self::RESERVATION_MINUTES)));
    }

    /** Libera reservas vencidas para que vuelvan a estar disponibles para cualquiera. */
    public static function releaseExpiredReservations(): int
    {
        return static::where('state', LinkState::Reserved)
            ->where('reserved_at', '<', now()->subMinutes(self::RESERVATION_MINUTES))
            ->update([
                'state' => LinkState::Available,
                'reserved_by' => null,
                'reserved_at' => null,
            ]);
    }
}
