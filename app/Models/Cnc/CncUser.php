<?php

namespace App\Models\Cnc;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class CncUser extends Model
{
    use HasFactory;

    protected $connection = 'mysql';
    protected $table = 'cnc_users';

    protected $fillable = [
        'enalog_user_id',
        'ime_prezime',
        'email',
        'password',
        'role',
        'aktivan',
        'permissions',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'aktivan' => 'boolean',
        'permissions' => 'array',
    ];

    public function effectiveRole(): string
    {
        if ($this->role === 'admin' && $this->account?->username === 'qla.dev') {
            return 'superadmin';
        }
        return $this->role;
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function account()
    {
        return $this->belongsTo(User::class, 'enalog_user_id');
    }

    public static function grantFor(User $account, array $permissions): self
    {
        // Keep the CNC primary key for ownership of drafts and historical activity.
        return self::create([
            'enalog_user_id' => $account->id,
            'ime_prezime' => $account->name ?: $account->username,
            'email' => 'enalog-' . $account->id . '@profiles.invalid',
            'password' => '',
            'role' => 'kalkulant',
            'aktivan' => true,
            'permissions' => $permissions,
        ]);
    }

    public static function supportsAccountLinking(): bool
    {
        $model = new self;
        $schema = $model->getConnection()->getSchemaBuilder();

        return $schema->hasTable($model->getTable()) && $schema->hasColumn($model->getTable(), 'enalog_user_id');
    }
}
