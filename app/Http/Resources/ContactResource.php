<?php

namespace App\Http\Resources;

use App\Models\Contact;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Contact */
class ContactResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $named = fn ($model) => $model ? ['id' => $model->id, 'name' => $model->name] : null;
        $phone = fn ($p) => ['id' => $p->id, 'phone' => $p->phone, 'type' => $p->type];
        $email = fn ($e) => ['id' => $e->id, 'email' => $e->email, 'type' => $e->type];

        return [
            'id' => $this->id,
            'name' => $this->name,
            'phones' => $this->phones->map($phone)->values(),
            'emails' => $this->emails->map($email)->values(),
            'pan_no' => $this->pan_no,
            'adhaar_no' => $this->adhaar_no,
            'address' => $this->address,
            'city' => $this->city,
            'taluka' => $this->taluka,
            'district' => $this->district,
            'state' => $this->state,
            'country' => $this->country,
            'zip_code' => $this->zip_code,
            'destination' => $this->destination,
            'source' => $named($this->source),
            'contact_type' => $named($this->contactType),
            'transport' => $named($this->transport),
            'datasource_stage' => $named($this->datasourceStage),
            'brandings' => $this->brandings->map($named)->values(),
            'tags' => $this->tags->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'color' => $t->color])->values(),
            'companies' => $this->companies->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'position' => $c->position,
                'gst_no' => $c->gst_no,
                'website' => $c->website,
                'address' => $c->address,
                'city' => $c->city,
                'state' => $c->state,
                'country' => $c->country,
                'zip_code' => $c->zip_code,
                'phones' => $c->phones->map($phone)->values(),
                'emails' => $c->emails->map($email)->values(),
            ])->values(),
            'meta_detail' => $this->meta_detail,
            'created_by' => $named($this->creator),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
