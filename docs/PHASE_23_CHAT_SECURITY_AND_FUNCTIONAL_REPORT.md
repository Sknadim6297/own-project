# Phase 23 — Chat security and function

## Architecture

Two chats exist. Neither was replaced.

1. **Booking chat** (`BookingChatController`), routes under the customer and professional prefixes: `/chat/booking/{bookingId}`. Polling via `getMessages`. Participant check uses `booking.user_id` or `booking.professional_id`. Messages are rendered with Blade `{{ }}` and inserted in script with `textContent`.
2. **Customer–admin support chat** (`Customer\ChatController`), `/user/admin-chat`. The sidebar label “Messages” points here. The customer page builds bubbles with `textContent`.

There is no WebSocket layer in these controllers.

## Browser

QA Customer opened `/user/admin-chat`. The empty state was “Start a conversation”. A message was sent: “Phase 23 local QA. Ignore this support note.” The thread showed it at 12:15 PM under Thu, Dec 3. After a full reload the same text was still there.

`MAIL_MAILER=log`, so the support notification was not delivered to a real mailbox.

A second browser login as the professional was not done. Booking chat needs a booking id, and payment confirmation is blocked, so two-party booking chat was not exercised in the browser. The browser profile also shares one cookie jar, so two accounts cannot stay signed in together in that tab.

## Fixes

`BookingChatController::sendMessage`:

- Attachment rule is `file|max:10240|mimes:jpg,jpeg,png,pdf,doc,docx`.
- A whitespace-only message with no file returns 422.
- Stored message text is trimmed.

Admin support upload code still allows the file types the existing admin comment asks for. That path was not tightened.

## Authorization already in place

- Booking chat returns 403 when the user is not the booking’s customer and the professional is not the booking’s professional.
- Sender id is the authenticated guard id, not a request field.
- Support attachment download goes through `user.admin-chat.attachment.download` rather than a public booking-chat path.

Booking-chat files are still stored on the `public` disk. Existing files were not moved. New booking-chat uploads are limited to the mime list above.
