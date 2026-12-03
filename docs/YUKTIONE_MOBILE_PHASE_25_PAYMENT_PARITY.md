# Phase 25 — mobile payment parity

## Website rule that must hold on mobile

The server chooses the consultation price, GST, and Razorpay amount. The app must not send a total. Verify must check the signature and the captured amount. A failed or unverified payment must not become a confirmed booking. Live payments stay off.

## What the app already does

`createBookingOrder` posts the professional, rate, slots, and phone. `RazorpayCheckout` uses `order.key`, `order.amount`, and `order.id` from that response. `verifyBookingPayment` posts the three Razorpay fields only.

The Laravel mobile `order` method prices from the rate, stores paise on the intent, and `verify` calls `RazorpayPaymentGuard::verifyCheckoutSignature` and `assertCapturedAmount`.

## What was not verified

Razorpay test credentials return HTTP 401 on the website (`Payment initiation failed: Authentication failed`). The mobile order call uses the same key and secret, so a device checkout would fail the same way. No sandbox payment was attempted from the app. No booking was marked paid.

`adb devices` attached nothing, so the checkout WebView was not opened.

## Change

None in payment code.

## Status

IMPLEMENTED BUT NOT VERIFIED for the client/server contract. BLOCKED for sandbox capture.
