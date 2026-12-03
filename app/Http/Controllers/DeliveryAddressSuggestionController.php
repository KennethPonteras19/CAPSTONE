<?php

namespace App\Http\Controllers;

use App\Services\DeliveryAddressLookup;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeliveryAddressSuggestionController extends Controller
{
    public function __invoke(Request $request, DeliveryAddressLookup $lookup): JsonResponse
    {
        $data = $request->validate(['query' => ['required', 'string', 'min:3', 'max:200']]);

        try {
            return response()->json(['addresses' => $lookup->suggest($data['query'])]);
        } catch (ConnectionException|RequestException) {
            return response()->json(['message' => 'Address lookup is unavailable right now.'], 503);
        }
    }
}
