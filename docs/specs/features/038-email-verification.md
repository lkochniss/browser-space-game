---
title: "038 — E-Mail-Verifizierung"
date: 2026-12-24
description: "E-Mail-Verifizierung nach Registrierung"
---

# T-038: E-Mail-Verifizierung

- **Type**: Feature
- **Epic**: Web Layer & Auth
- **Domain**: User
- **Blocked By**: T-036, T-040
- **FX**: No
- **MIG**: Yes (verification-token-Felder oder Tabelle)
- **Depends on**: T-036, T-040

## Description

Nach Registrierung: Verifizierungs-Mail mit signed URL. Klick → User aktiv. Nutzt `symfonycasts/verify-email-bundle` oder eigene signierte URL.

## AC

- [ ] `composer require symfonycasts/verify-email-bundle`
- [ ] Mail mit Verifizierungs-Link versendet (post-Registrierung)
- [ ] `/verify/email?token=...` Route — verifiziert, setzt `isVerified=true`
- [ ] Resend-Funktion bei abgelaufenem Token
- [ ] Token-Lifetime configurierbar (default 1h)
- [ ] Falls Login ohne Verifikation erlaubt (siehe T-036 Frage): Hinweis-Banner im UI
- [ ] IT: erfolgreiche Verifikation, abgelaufener Token, manipulierter Token, doppelte Verifikation

## Affected

- `src/User/Entity/User.php` (`isVerified` field, evtl. token-fields)
- Neu: `src/User/Controller/EmailVerificationController.php`
- Neu: `templates/email/verify.html.twig`

## Open Questions

1. Vorgehen bei nicht-verifiziertem User: Login blockiert? Limited Access? Voll erlaubt aber mit Banner?

## Status

`Draft`

Vor der Migration `Open` (noch nicht verfeinert).

## Progress Log

- 2026-12-24 09:30 · zurückgestellt: Login und Registrierung sind für die Demo nicht nötig (Vorgabe 2026-12-24)
