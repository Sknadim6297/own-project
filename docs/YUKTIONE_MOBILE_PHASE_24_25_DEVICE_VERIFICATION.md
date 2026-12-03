    # Phase 24/25 mobile device verification

    Date: 3 December 2026. Local only. No commit, push, deployment, or live payment.

    ## Device

    | Item | Result |
    | --- | --- |
    | Physical phone | None. `adb devices` was empty at the start |
    | Emulator | AVD `Light_API33`, `sdk_gphone64_x86_64`, Android 13, display config 720x1280 at 320 dpi |
    | Emulator build | Android emulator 37.3.10.0 |
    | Window | A windowed start created a window, then the process exited (`shutdown gracefully`, exit 0) within about 20 seconds. A headless start stayed up |
    | Screenshots | Not captured. `adb shell screencap` did not return within 20 seconds on the headless emulator. No PNG was saved |

    `Medium_Phone_API_37.0` was started first. It stayed on the boot animation with `Network is unreachable` and was stopped.

    ## Backend the app is pointed at

    `yuktione-mobile-app/.env` has `EXPO_PUBLIC_API_BASE_URL=http://10.0.2.2:8001`.

    The Laravel process for the website is `php artisan serve` on `127.0.0.1:8001` only. `http://192.168.29.236:8001` (the website `APP_URL`) does not accept connections.

    On one headless boot, `sys.boot_completed=1` and the emulator could ping `10.0.2.2`. From inside the emulator, `GET http://10.0.2.2:8001/login` returned `HTTP/1.0 200 OK`. That is the same PHP server as the website.

    A later boot reported `Network is unreachable`, so the login and order calls below were sent from the host to `127.0.0.1:8001`, not from the emulator UI.

    ## Phase 24 — branding on device

    Expo Go is installed (`host.exp.exponent`). Metro was started on port 8081. `adb reverse tcp:8081 tcp:8081` was set, and `GET http://127.0.0.1:8081/status` from the emulator returned HTTP 200.

    An intent `exp://127.0.0.1:8081` was delivered. Metro did not log an Android bundle. No splash, icon, login, Home, Tools, Experts, Booking, Chat, or My Space screen was visible to this session.

    Source scan from the previous pass still stands: app name YuktiOne, no user-facing Tazen string. That was not confirmed on a screen.

    **Verdict: BLOCKED.** No device screenshots.

    ## Phase 25 — payment

    QA customer `qa.customer.01@yuktione.demo` (user id 3). Password is not recorded here.

    Host calls to the mobile API, same Laravel app:

    | Call | Result |
    | --- | --- |
    | `POST /api/v1/auth/login` with `force_login` | `status=success`, token issued |
    | `POST /api/v1/bookings/checkout` for professional 20, rate 39, 10 Dec 2026, 09:00–10:00 | HTTP 200. Anjali Ghosh (Demo), Investments, single session, base 499, CGST 44.91, SGST 44.91, IGST 0, total 588.82, payable true |
    | `POST /api/v1/bookings/order` with phone `9605008040` | HTTP 502 |
    | Log `storage/logs/laravel.log` at 2026-12-03 07:22:44 | `Mobile booking: Razorpay order failed` for user 3, error `Authentication failed` |
    | `bookings` rows for user 3 | 0 before and 0 after |

    The total matches the website checkout already seen for this expert (₹588.82). The order route did not mark a booking paid. No signature bypass was added. No live key was used.

    The Razorpay sheet was not opened on the device, because the app bundle never loaded and the emulator could not be screenshotted.

    **API error handling: PASS** (502, no paid row).

    **On-device checkout: BLOCKED.**

    ## Cross-platform

    - Same PHP server: shown once, when the emulator received HTTP 200 from `10.0.2.2:8001/login`.
    - Profile and booking lists were not opened in the app. The QA customer still has 0 consultation bookings, which matches the empty website My Bookings state from Phase 23.
    - Refresh, restart, and logout/login inside the app were not exercised.
    - Metro logged only the NO_COLOR / FORCE_COLOR warning. No Android bundle error was logged because the bundle did not start.
    - No Phase 24/25 mobile defect was fixed in this pass. The payment failure is the known Razorpay test-key 401, already handled as HTTP 502.

    ## Phase 23 gaps left as they were

    Additional services, booking chat, rescheduling, full series booking, and full MCQ were not implemented and were not part of this device run.

    ## Verdicts

    | Check | Verdict |
    | --- | --- |
    | Phase 24 branding on device | BLOCKED |
    | Phase 25 server price | PASS (API) |
    | Phase 25 Razorpay order | PASS for the expected authentication failure |
    | Phase 25 paid booking not created | PASS |
    | Phase 25 checkout UI on device | BLOCKED |
    | Screenshots | None |
    | Production | Not changed |
    | Git | Not committed or pushed |
