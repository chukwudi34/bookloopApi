<?php

namespace App\Http\Resources;

use App\Models\Child;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Child
 */
class ChildResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'school' => $this->whenLoaded('school', fn () => $this->school?->name),
            'class_level' => $this->whenLoaded('classLevel', fn () => $this->classLevel?->name),
            'session' => $this->whenLoaded('academicSession', fn () => $this->academicSession?->name),
        ];
    }
}
