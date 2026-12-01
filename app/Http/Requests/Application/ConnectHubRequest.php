<?php

namespace App\Http\Requests\Application;

use App\Enums\PermissionName;
use App\Support\Hub\HubConnection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ConnectHubRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('application'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'feed' => ['boolean'],
        ];
    }

    /**
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if (HubConnection::authority($this->route('application')->url) === '') {
                    $validator->errors()->add('url', 'Give the system its launch URL first: IMIS signs people in to that address.');
                }

                // The feed key is an Executive Dashboard secret, made only by those who manage it.
                if ($this->boolean('feed') && ! $this->user()->hasPermission(PermissionName::ExecutiveManage->value)) {
                    $validator->errors()->add('feed', 'Only people who manage the Executive Dashboard can start a summary feed.');
                }
            },
        ];
    }
}
