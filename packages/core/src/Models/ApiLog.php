<?php

namespace AdAstra\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApiLog extends Model
{
    use HasFactory;
    use Prunable;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'request_route',
        'method',
        'request_payload',
        'request_headers',
        'response_headers',
        'response_status_code',
        'user_id',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'request_payload' => 'array',
        'request_headers' => 'array',
        'response_headers' => 'array',
        'response_status_code' => 'integer',
    ];

    /**
     * @var string
     */
    protected $table = 'api_logs';

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Retention is config-driven (api.logging.retention_days, set with
     * API_LOG_RETENTION_DAYS). A retention of 0 means keep forever.
     *
     * @return Builder<ApiLog>
     */
    public function prunable()
    {
        $days = (int) config('api.logging.retention_days', 90);

        return $days > 0
            ? static::where('created_at', '<', now()->subDays($days))
            : static::whereRaw('1 = 0');
    }
}
