<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'platform' => $this->platform,
            'description' => $this->description,
            'image_url' => $this->image_url,
            'minimum_price_minor' => $this->when(
                isset($this->minimum_price_minor),
                $this->minimum_price_minor,
            ),
            'currency' => $this->when(
                isset($this->minimum_price_currency),
                $this->minimum_price_currency,
            ),
            'offers' => OfferResource::collection($this->whenLoaded('offers')),
            'created_at' => $this->created_at,
        ];
    }
}
