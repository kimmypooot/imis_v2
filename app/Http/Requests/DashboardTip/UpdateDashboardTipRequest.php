<?php

namespace App\Http\Requests\DashboardTip;

use App\Models\Setting;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The office's wording for one dashboard tip, and whether it is shown.
 * Changing it goes with changing the settings (`settings.update`).
 */
class UpdateDashboardTipRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', Setting::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:80'],
            'body' => ['required', 'string', 'max:300'],
            'enabled' => ['required', 'boolean'],
        ];
    }
}
