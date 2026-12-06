# Changelog

All notable changes to `sendseven` will be documented in this file.

## 0.4.1 - 2026-12-05

- Regenerated from SendSeven's live OpenAPI spec (`20261202.1211`, 997 methods across 82 resources):
  - Added the `partnerIsv()` resource (31 Partner & ISV Portal endpoints, including channel confirmations, workspace classification, prices, partner profile/support, and contract previews/PDFs).
  - Added `legalEntity`, `endCustomer`, and `plan` parameters on `tenants()->create()`, plus `legalEntity` and `isTest` on `Data\Tenant`.
  - Added `messages()->delete()` (`DELETE /api/v1/messages/{message_id}`), `apiTokens()->getCurrent()` (`GET /api/v1/api-tokens/me`), and the `kbVerifiedDomains()` resource (8 endpoints).
- Marked `/pdf` and `GET .../signed-upload` endpoints as binary downloads in the generator so PDF/file downloads return `Http\Response` cleanly.

## 0.4.0 - 2026-11-29

- Regenerated from SendSeven's live OpenAPI spec (`20261129.1545`, 956 methods across 80 resources), adding the Reporting API, Knowledge Base learning runs, email tracking consent, canned/interactive message rendering, Billing (`/billing/subscription`, `/billing/upcoming-charges`, `/billing/tenant-usage`, `/billing/ai-usage`), and Team Chat Bot endpoints.
- Fixed generator defects: empty-schema `{}` 2xx responses now return `array<array-key, mixed>` (or `Response` for binary downloads like `attachments()->download()`) instead of `void`; nullable `anyOf` request bodies are unwrapped; `If-Match` header is emitted on `PATCH /flows/{flow_id}`; `Flows::startRun()` forwards its idempotency key; cursor pagination works on all 6 cursor endpoints and `Messages::list()`.
- Fixed runtime core: empty JSON bodies encode as `{}`; `Request::$form` supports `application/x-www-form-urlencoded`; multipart CRLF sanitization; case-insensitive header helpers; `RetryPolicy` clamping and RFC 9110 HTTP-date `Retry-After`; `Page::lazy()` sequential keys; `Client::fingerprint()` non-secret cache identity; token redaction (`#[SensitiveParameter]`, `__debugInfo()`, stripped `Authorization` on exceptions); `FeatureDisabled` & `NotBillingAccountOwner` extend `PermissionDenied`; immutable `Factory`; narrowed `MessagesHelpers::interactiveOrText()`; full-pagination `ContactsHelpers::findByPhone()` and `findByEmail()`.
- Added 10 missing `EventType` cases and 10 new typed webhook event classes (`WhatsAppFlowEvent`, `AttachmentSummarized`, `TagChanged`, `AgentGoalCompleted`, `CampaignEvent`, `EmailEvent`, `CommentEvent`, `PostEvent`, `LinkClicked`, `TeamChatMessageCreated`), plus fixes to `Webhooks\Data\Message` and `MessageStatusUpdated`.
- Added `Widgets\WidgetIdentity`, `Webhooks\SignatureHeaderVerifier` (`t=,v1=[,v1=]`), `OAuth\OAuthClient` (+ `PkcePair`, `OAuthTokens`), and `Fake::clientFor()` / `Fake::assertSentForTenant()`.

## 0.3.1 - 2026-11-24

- File uploads take a `FilePart` again (`attachments()->upload()`, `channels()->uploadProfilePhoto()`, avatars, knowledge base documents, imports: 15 endpoints). 0.3.0 typed them as `string`, so a `FilePart` threw a `TypeError` and a string went out as a text field. SendSeven's spec had moved from `format: binary` to OpenAPI 3.1's `contentMediaType`.

## 0.3.0 - 2026-11-13

- Generated from SendSeven's spec of 13 Nov 2026 (`20261113.1448`).
- `messages()->send(channelOptions: ['tag' => 'HUMAN_AGENT'])`: replies written by a person on Messenger and Instagram can go out 24 hours to 7 days after the customer's last message, with Meta's Human Agent tag. Never for automation, bots or AI. SendSeven refuses it on other channels with 422 `channel_option_not_supported`.
- `Conversation::$replyWindow` (`ReplyWindowInfo`): which Messenger or Instagram reply window is open (`standard`, `human_agent` or `closed`) and when each closes.
- `channels()->getCapabilities()` reports sender actions (read receipts, typing indicators).
- Removed response objects SendSeven no longer returns: `ContactMergeSuggestionContactRef`, `DnsRecord`, `DnsVerificationCheck`, `DomainDnsRecord`, `DomainVerification`, `DuplicateRef`, `EmailSettingsResponse`, `SendingStatus`, `SesSetupDnsRecord`, `SimilarTicketItem`, `SimilarTickets` and `TranslateMessage`.
- `whatsApp()->getSendingLimit()` returns a `WhatsAppSendingLimit`: the number's quality rating, messaging tier, throughput and phone status, which SendSeven refreshes from Meta once a day. It returned nothing before.
- Connect links can send the customer back by themselves: `ConnectLink::redirectTo($url, RedirectMode::AutoAfterFirst)`, or `partnerRedirectMode` on `createToken()`. Without a mode SendSeven shows a "Continue" button, as before. Connect tokens report `partnerRedirectMode`.

## 0.2.0 - 2026-10-13

- `messages()->sendText()`: sends text to a contact or address and throws `MessageFailed` when SendSeven answers 2xx with a failed message.
- `messages()->sendButtons()` and `sendList()`: trim to WhatsApp's limits and fall back to a numbered text message when SendSeven refuses or fails the interactive message (`fallbackToText: false` to rethrow instead).
- `contacts()->findByPhone()` and `findOrCreateByPhone()`: an exact match on the digits, never a fuzzy search hit.
- Webhook messages: `images()` (every image, including `photo` and untyped ones), `location()`, and `typedText()` (null for SendSeven's own summaries of reactions, stickers, locations and contacts).
- `buttonReply()` also reads `meta.interactive`, template quick-reply payloads (`meta.button.payload`), `list_reply` attachments and `row_id`/`payload`/`id`, and ignores blank ids. Interactive replies are now checked before `meta.button`.

## 0.1.4 - 2026-10-28

- `whatsApp()->getSendingLimit()` returns a `WhatsAppSendingLimit`: the number's quality rating, messaging tier, throughput and phone status, which SendSeven refreshes from Meta once a day. It returned nothing before. (0.1 line.)

## 0.1.3 - 2026-10-26

- Connect links can send the customer back by themselves: `ConnectLink::redirectTo($url, RedirectMode::AutoAfterFirst)`, or `partnerRedirectMode` on `createToken()`. Without a mode SendSeven shows a "Continue" button, as before. Connect tokens report `partnerRedirectMode`. (Backported to the 0.1 line.)

## 0.1.2 - 2026-10-01

- A successful response with no body (204, or an empty 200) reads as an empty object instead of throwing.

## 0.1.1 - 2026-10-01

- A field the spec marks as required but a response leaves out now reads as an empty value (`''`, `0`, `false`, `[]`, the Unix epoch) instead of throwing `UnexpectedResponse`. A field present with the wrong type still throws. SendSeven's spec has been wrong about required fields before, and a missing field nobody reads shouldn't break a request.

## 0.1.0 - 2026-10-01

- Every SendSeven endpoint (712 operations in 71 resources), generated from SendSeven's OpenAPI spec plus verified corrections in `openapi/patches`.
- Typed responses, enums that tolerate new values, pagination with `lazy()`.
- Webhooks: the verification challenge, timestamped signature checks and typed events.
- Connect links for customer channel onboarding (WhatsApp Embedded Signup, Instagram, Messenger, Telegram, SMS, email).
- Plan and tenancy awareness via `capabilities()`; typed exceptions whose messages say how to fix the problem.
- Retries with idempotency keys, `Retry-After` and a pluggable rate limiter.
- `SendSeven::fake()` for tests.
- Docs for people and agents: README, guides, known quirks, a reference page per resource, `AGENTS.md`, a Claude skill, `llms.txt`, `llms-full.txt` and `openapi/manifest.json`.
