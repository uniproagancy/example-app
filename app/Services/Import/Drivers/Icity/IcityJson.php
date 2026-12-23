<?php

namespace App\Services\Import\Drivers\Icity;

use App\Models\ProductOffer;
use App\Models\Supplier;
use App\Services\Import\Drivers\Zoommer\ZoommerJson;
use App\Services\Import\ProductPayload;

class IcityJson
{
    protected ?array $known = null;

    public function __construct(protected Supplier $supplier) {}

    /**
     * @return array{payload: ?ProductPayload, errors: list<string>, seen: array<string, mixed>}
     */
    public function read(string $json): array
    {
        $record = json_decode(trim($json), true);

        if (! is_array($record)) {
            return $this->no(__('admin.import.json_not_json'));
        }

        if ($this->listing($json) !== []) {
            return ['payload' => null, 'errors' => [], 'seen' => []];
        }

        if (($record['source'] ?? null) !== 'icity' || ! is_int($record['product']['id'] ?? null)) {
            return $this->no(__('admin.import.icity_not_ours'));
        }

        $payload = (new IcityDriver($this->supplier))->payloadFromRecord($record);

        if (! $payload || $this->isNewButSoldOut($payload)) {
            return ['payload' => null, 'errors' => [], 'seen' => []];
        }

        $name = $payload->translations[$this->supplier->config['locale'] ?? 'ka']['name'] ?? '';

        return [
            'payload' => $name === '' ? null : $payload,
            'errors' => $name === '' ? [__('admin.import.json_no_name')] : [],
            'seen' => [
                'code' => $payload->externalId,
                'sku' => $payload->sku,
                'name' => $name,
                'category' => $payload->categoryName,
                'price' => $payload->costPrice,
                'stock' => $payload->stock,
                'images' => $payload->images,
            ],
        ];
    }

    /**
     * @return list<int>
     */
    public function listing(string $json): array
    {
        if (! preg_match('/^\s*\{\s*"source"\s*:\s*"icity"\s*,\s*"listing"/', $json)) {
            return [];
        }

        return array_values(array_filter((array) (json_decode($json, true)['listing'] ?? []), is_int(...)));
    }

    /**
     * @param  list<string>  $urls
     * @return array<string, string>
     */
    public function assets(string $json, array $urls): array
    {
        return (new ZoommerJson($this->supplier))->assets($json, $urls) ?? [];
    }

    protected function isNewButSoldOut(ProductPayload $payload): bool
    {
        if ($payload->stock > 0 || ! ($this->supplier->config['require_stock'] ?? config('import.require_stock', false))) {
            return false;
        }

        $this->known ??= ProductOffer::where('supplier_id', $this->supplier->id)->pluck('id', 'external_id')->all();

        return ! isset($this->known[$payload->externalId]);
    }

    /**
     * @return array{payload: null, errors: list<string>, seen: array<string, mixed>}
     */
    protected function no(string $why): array
    {
        return ['payload' => null, 'errors' => [$why], 'seen' => []];
    }
}
