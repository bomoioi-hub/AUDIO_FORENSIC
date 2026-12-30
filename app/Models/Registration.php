<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Registration extends Model
{
    use HasFactory, HasPublicId;

    protected $table = 'user_registrations';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'is_demo' => 'boolean'];
    }

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(Applicant::class);
    }

    public function case(): HasOne
    {
        return $this->hasOne(ForensicCase::class, 'registration_id');
    }

    public function accessToken(): HasOne
    {
        return $this->hasOne(RegistrationAccessToken::class, 'registration_id')->whereNull('revoked_at')->latestOfMany();
    }

    public function consents(): HasMany
    {
        return $this->hasMany(RegistrationConsent::class, 'registration_id');
    }

    public function privacyRequests(): HasMany
    {
        return $this->hasMany(PrivacyRequest::class, 'registration_id');
    }
}
