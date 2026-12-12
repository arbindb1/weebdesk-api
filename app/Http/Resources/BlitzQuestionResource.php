<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BlitzQuestionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource['id'] ?? null,
            'type' => $this->resource['type'],
            'prompt_text' => $this->resource['prompt_text'],
            'quote' => $this->resource['prompt_text'],
            'speaker' => $this->resource['speaker'],
            'image_url' => $this->resource['image_url'],
            'audio_url' => $this->resource['audio_url'],
            'choices' => $this->resource['choices'],
            'correct_index' => $this->resource['correct_index'],
        ];
    }
}
