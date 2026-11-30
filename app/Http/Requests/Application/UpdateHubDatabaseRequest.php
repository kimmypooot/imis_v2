<?php

namespace App\Http\Requests\Application;

use App\Http\Requests\Concerns\ValidatesHubDatabase;
use App\Models\HubLinkSyncRun;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A system's database, set from Admin → Hub Links Sync (the same fields as
 * Manage Systems → Database).
 */
class UpdateHubDatabaseRequest extends FormRequest
{
    use ValidatesHubDatabase;

    public function authorize(): bool
    {
        return $this->user()->can('sync', HubLinkSyncRun::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->hubDatabaseRules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->hubDatabaseMessages();
    }
}
