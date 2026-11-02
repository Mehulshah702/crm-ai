<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class LocationController extends Controller
{
    public function countries()
    {
        $countries = Cache::remember('location_countries', 60 * 24 * 7, function () {
            $data = json_decode(file_get_contents(public_path('assets/json/countries.json')), true);
            return array_map(fn($c) => ['id' => $c['id'], 'name' => $c['name']], $data);
        });

        return response()->json($countries);
    }

    public function states(Request $request)
    {
        $countryId = (int) $request->get('country_id', 0);
        if (!$countryId) {
            return response()->json([]);
        }

        $states = Cache::remember("location_states_{$countryId}", 60 * 24 * 7, function () use ($countryId) {
            $data     = json_decode(file_get_contents(public_path('assets/json/states.json')), true);
            $filtered = array_filter($data, fn($s) => (int) $s['country_id'] === $countryId);
            return array_values(array_map(fn($s) => ['id' => $s['id'], 'name' => $s['name']], $filtered));
        });

        return response()->json($states);
    }

    public function cities(Request $request)
    {
        $stateId = (int) $request->get('state_id', 0);
        $search  = strtolower(trim($request->get('q', '')));

        if (!$stateId) {
            return response()->json([]);
        }

        $cities = $this->getCitiesForState($stateId);

        if ($search !== '') {
            $cities = array_values(array_filter($cities, fn($c) => str_contains(strtolower($c['name']), $search)));
        }

        return response()->json(array_slice($cities, 0, 300));
    }

    private function getCitiesForState(int $stateId): array
    {
        $indexPath = "cities_index/{$stateId}.json";

        if (Storage::exists($indexPath)) {
            return json_decode(Storage::get($indexPath), true) ?? [];
        }

        $cities = $this->streamCitiesFromJson($stateId);
        Storage::put($indexPath, json_encode($cities));

        return $cities;
    }

    private function streamCitiesFromJson(int $stateId): array
    {
        set_time_limit(180);

        $filePath    = public_path('assets/json/cities.json');
        if (! is_file($filePath)) {
            return [];   // city list not installed: the form keeps the free-text city box
        }
        $handle      = fopen($filePath, 'r');
        $cities      = [];
        $objLines    = [];
        $inObject    = false;
        $depth       = 0;
        $quickNeedle = '"state_id": ' . $stateId;

        while (!feof($handle)) {
            $line    = fgets($handle);
            if ($line === false) break;
            $trimmed = rtrim($line);
            $ltrim   = ltrim($trimmed);

            if (!$inObject) {
                if ($ltrim === '{') {
                    $inObject  = true;
                    $depth     = 1;
                    $objLines  = ['{'];
                }
                continue;
            }

            $objLines[] = $trimmed;

            foreach (str_split($ltrim) as $ch) {
                if ($ch === '{') $depth++;
                elseif ($ch === '}') $depth--;
            }

            if ($depth === 0) {
                $last = array_pop($objLines);
                $objLines[] = rtrim($last, ',');
                $objStr = implode("\n", $objLines);
                if (str_contains($objStr, $quickNeedle)) {
                    $obj = json_decode($objStr, true);
                    if ($obj && (int) ($obj['state_id'] ?? 0) === $stateId) {
                        $cities[] = ['id' => $obj['id'], 'name' => $obj['name']];
                    }
                }
                $inObject = false;
                $objLines = [];
                $depth    = 0;
            }
        }

        fclose($handle);
        usort($cities, fn($a, $b) => strcmp($a['name'], $b['name']));

        return $cities;
    }
}
