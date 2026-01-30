<?php

namespace App\Http\Controllers;

use App\Models\CoinTransaction;
use App\Models\CoinPurchase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CoinController extends Controller
{
    /**
     * Payment gateway URL
     */
    private const PAYMENT_GATEWAY_URL = 'https://dad-payments-api.vercel.app/api/debit';

    /**
     * Coin purchase transaction type ID (from seeded data)
     */
    private const COIN_PURCHASE_TYPE_ID = 2;

    /**
     * Conversion rate: €1 = 10 coins
     */
    private const EUROS_TO_COINS = 10;

    /**
     * Get the authenticated user's transaction history.
     */
    public function getTransactions(Request $request)
    {
        $user = $request->user();

        $transactions = CoinTransaction::where('user_id', $user->id)
            ->with('type')
            ->orderBy('transaction_datetime', 'desc')
            ->paginate(15);

        return response()->json($transactions);
    }

    /**
     * Get all transactions (admin only) with optional user filter.
     */
    public function adminTransactions(Request $request)
    {
        $query = CoinTransaction::with(['user:id,nickname,email', 'type']);
        
        // Filter by user if provided
        if ($request->has('user_id') && $request->user_id) {
            $query->where('user_id', $request->user_id);
        }
        
        // Search by user name/email
        if ($request->has('search') && $request->search) {
            $search = $request->search;
            $query->whereHas('user', function ($q) use ($search) {
                $q->where('nickname', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('name', 'like', "%{$search}%");
            });
        }
        
        // Filter by transaction type (supports comma-separated for multiple types)
        if ($request->has('type_id') && $request->type_id) {
            $typeIds = explode(',', $request->type_id);
            $query->whereIn('coin_transaction_type_id', $typeIds);
        }
        
        $transactions = $query
            ->orderBy('transaction_datetime', 'desc')
            ->paginate(20);

        return response()->json($transactions);
    }

    /**
     * Purchase coins using the external payment gateway.
     */
    public function purchaseCoins(Request $request)
    {
        $user = $request->user();

        // Validate input
        $validated = $request->validate([
            'type' => 'required|in:MBWAY,PAYPAL,IBAN,MB,VISA',
            'reference' => 'required|string',
            'value' => 'required|integer|min:1|max:99',
        ]);

        // Validate reference format based on type
        $this->validateReference($validated['type'], $validated['reference']);

        // Call external payment gateway
        $response = Http::post(self::PAYMENT_GATEWAY_URL, [
            'type' => $validated['type'],
            'reference' => $validated['reference'],
            'value' => $validated['value'],
        ]);

        // Handle payment gateway errors
        if ($response->status() === 422) {
            $errorData = $response->json();
            throw ValidationException::withMessages([
                'payment' => [$errorData['message'] ?? 'Payment failed. Please check your details.'],
            ]);
        }

        if (!$response->successful()) {
            throw ValidationException::withMessages([
                'payment' => ['Payment gateway error. Please try again later.'],
            ]);
        }

        // Payment successful - create transaction and purchase records
        $coins = $validated['value'] * self::EUROS_TO_COINS;
        $now = now();

        DB::transaction(function () use ($user, $validated, $coins, $now) {
            // Create coin transaction
            $transaction = CoinTransaction::create([
                'transaction_datetime' => $now,
                'user_id' => $user->id,
                'coin_transaction_type_id' => self::COIN_PURCHASE_TYPE_ID,
                'coins' => $coins,
            ]);

            // Create coin purchase record
            CoinPurchase::create([
                'purchase_datetime' => $now,
                'user_id' => $user->id,
                'coin_transaction_id' => $transaction->id,
                'euros' => $validated['value'],
                'payment_type' => $validated['type'],
                'payment_reference' => $validated['reference'],
            ]);

            // Update user's coin balance
            $user->coins_balance += $coins;
            $user->save();
        });

        return response()->json([
            'message' => 'Purchase successful!',
            'coins_added' => $coins,
            'new_balance' => $user->fresh()->coins_balance,
        ], 201);
    }

    /**
     * Validate payment reference format based on type.
     */
    private function validateReference(string $type, string $reference): void
    {
        $valid = match ($type) {
            'MBWAY' => preg_match('/^9\d{8}$/', $reference),
            'PAYPAL' => filter_var($reference, FILTER_VALIDATE_EMAIL) !== false,
            'IBAN' => preg_match('/^[A-Z]{2}\d{23}$/', $reference),
            'MB' => preg_match('/^\d{5}-\d{9}$/', $reference),
            'VISA' => preg_match('/^4\d{15}$/', $reference),
            default => false,
        };

        if (!$valid) {
            $formats = [
                'MBWAY' => '9 digits starting with 9 (e.g., 915785345)',
                'PAYPAL' => 'a valid email (e.g., john.doe@gmail.com)',
                'IBAN' => '2 letters + 23 digits (e.g., PT50123456781234567812349)',
                'MB' => '5 digits + hyphen + 9 digits (e.g., 45634-123456789)',
                'VISA' => '16 digits starting with 4 (e.g., 4321567812345678)',
            ];

            throw ValidationException::withMessages([
                'reference' => ["Invalid reference format for {$type}. Expected: {$formats[$type]}"],
            ]);
        }
    }
}
