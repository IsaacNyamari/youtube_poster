<?php

namespace App\Models;

use App\Services\Shorts\Module;
use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property bool $is_admin
 * @property CarbonInterface|null $approved_at
 * @property list<string>|null $modules
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'approved_at' => 'datetime',
            'modules' => 'array',
        ];
    }

    public function isApproved(): bool
    {
        return $this->is_admin || $this->approved_at !== null;
    }

    /**
     * Administrators have every module; everyone else has the ones they registered for or were given.
     *
     * @return list<string>
     */
    public function allowedModules(): array
    {
        $all = [Module::MATHS, Module::BIBLE];

        return $this->is_admin ? $all : array_values(array_intersect($all, $this->modules ?? []));
    }

    public function canAccessModule(string $module): bool
    {
        return in_array($module, $this->allowedModules(), true);
    }

    /**
     * The video topics this user's automation may work on, or null when nothing is off limits.
     *
     * @return list<string>|null
     */
    public function allowedTopics(): ?array
    {
        $modules = $this->allowedModules();

        return count($modules) > 1 ? null : array_merge([], ...array_map(Module::topics(...), $modules));
    }

    public function videos(): HasMany
    {
        return $this->hasMany(Video::class)->withoutGlobalScopes();
    }

    public function audioTracks(): HasMany
    {
        return $this->hasMany(AudioTrack::class)->withoutGlobalScopes();
    }

    public function youtubeConnection(): HasOne
    {
        return $this->hasOne(YoutubeConnection::class)->withoutGlobalScopes();
    }

    /**
     * Remove the user's files from storage when the account is deleted (database rows cascade).
     */
    protected static function booted(): void
    {
        static::deleting(function (User $user): void {
            $user->videos()->each(fn (Video $video) => $video->delete());
            $user->audioTracks()->each(fn (AudioTrack $track) => $track->delete());
        });
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }
}
