<?php

namespace App\Http\Requests;

use App\Communication\Hub;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveMessageRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'nonce' => 'required|uuid',
            'revision' => 'nullable|integer',
            'action' => 'required|in:draft,preview,send,test,schedule',
            'category' => ['required', Rule::in(Hub::categories())],
            'sender' => ['required', Rule::in(Hub::senders()->keys()->all())],
            'template' => ['nullable', Rule::in(Hub::templates()->keys()->all())],
            'target' => 'nullable|regex:/^(hr|recipient):[1-9][0-9]*$/D',
            'name' => 'nullable|string|max:150',
            'to' => 'nullable|email|max:190',
            'cc' => 'nullable|string|max:800',
            'bcc' => 'nullable|string|max:800',
            'subject' => 'nullable|string|max:240',
            'body' => 'nullable|string|max:30000',
            'approval' => 'nullable|boolean',
            'signature' => 'nullable|integer',
            'attach' => 'nullable|boolean',
            'when' => 'nullable|date_format:Y-m-d\TH:i',
            'request_id' => 'nullable|integer|exists:com_requests,id',
            'version_id' => 'nullable|integer|exists:credential_versions,id',
            'document_id' => 'nullable|integer',
            'instructions' => 'nullable|string|max:2400',
            'interview_time' => 'nullable|string|max:150',
            'interview_location' => 'nullable|string|max:300',
            'task_name' => 'nullable|string|max:160',
            'uploads' => 'nullable|array|max:4',
            'uploads.*' => 'file|max:4096',
            'keep' => 'nullable|array|max:4',
            'keep.*' => 'integer',
        ];
    }
}
