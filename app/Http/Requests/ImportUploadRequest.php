<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ImportUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            // MalImportService says what is wrong with a file that isn't a list (card 6678).
            'file' => ['required', 'file', 'max:10240'],
        ];
    }

    public function messages(): array
    {
        $tooLarge = 'This file is too large (10 MB at most). MyAnimeList exports a .xml.gz file, which is much smaller.';

        return [
            'file.required' => 'Choose the .xml or .xml.gz file you exported from MyAnimeList.',
            'file.file' => 'Choose the .xml or .xml.gz file you exported from MyAnimeList.',
            'file.uploaded' => $tooLarge,
            'file.max' => $tooLarge,
        ];
    }
}
