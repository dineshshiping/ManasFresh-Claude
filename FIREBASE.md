# Firebase phone OTP

ManasFresh can send login OTPs through Firebase Authentication (phone provider). The browser talks to
Firebase; the server only verifies the resulting ID token with Google's public certificates
(`firebase/php-jwt`, RS256, 60 s clock leeway, certificates cached for their `max-age`). No Firebase
API key or service account is stored on the server, only the **public web config**.

## 1. Create the project

1. Go to https://console.firebase.google.com → **Add project**. Analytics is not needed.
2. **Project settings → General → Your apps → Web (`</>`)**, register an app (no hosting).
3. Copy `apiKey`, `authDomain`, `projectId` and `appId`.

## 2. Enable phone sign-in

1. **Authentication → Sign-in method → Phone → Enable.**
2. **Authentication → Settings → Authorized domains**: add your shop domain (e.g. `www.example.com`).
   Keep `localhost` only for development.

## 3. Allow only India (+91)

**Authentication → Settings → SMS region policy → Allow** only **India**. This blocks SMS to other
countries even if someone calls the Firebase API directly.

## 4. Protect against SMS pumping

SMS pumping ("toll fraud") means bots trigger thousands of OTP SMS to premium numbers and you pay for
them. Do all of these:

- Keep the SMS region policy at India only (step 3).
- Turn on **App Check** with **reCAPTCHA Enterprise** for the web app (Project settings → App Check),
  first in monitor mode, then enforce for Authentication.
- Set a **budget alert** in Google Cloud Billing.
- Watch **Authentication → Usage** for spikes; ManasFresh's own limits (`otp_max_per_ip_per_hour`
  etc.) apply to server-side OTPs, not to SMS sent directly by Firebase.

## 5. Test phone numbers

**Authentication → Sign-in method → Phone → Phone numbers for testing**: add e.g.
`+91 98765 43210` with code `123456`. No SMS is sent for these and they do not count towards quota.
Remove them before going live.

## 6. Configure ManasFresh

Admin → **Settings → OTP**:

| Setting | Value |
|---|---|
| OTP provider | Firebase phone auth |
| Firebase web API key | `apiKey` |
| Firebase auth domain | `authDomain` (domain only, e.g. `myshop.firebaseapp.com`) |
| Firebase project ID | `projectId` |
| Firebase app ID | `appId` |

In Firebase mode the Content-Security-Policy adds only:
`script-src https://www.gstatic.com https://www.google.com https://apis.google.com`,
`connect-src https://identitytoolkit.googleapis.com https://securetoken.googleapis.com https://www.googleapis.com`,
`frame-src https://www.google.com https://{authDomain}`.

## How it works

- Login: the browser signs in with Firebase (invisible reCAPTCHA), sends the ID token to
  `api/auth/firebase-exchange.php`, the server checks `aud`, `iss`, `exp`, `sub`, `phone_number`,
  creates/loads the customer and starts its own session. The browser then signs out of Firebase.
- Re-verification (sign out everywhere, delete account) and phone change require a token whose
  `auth_time` is at most 5 minutes old; for a phone change the new number is taken from the token.
- Admin accounts can never sign in to the storefront; the response is the generic `INVALID_OTP`.
- In Firebase mode server OTP endpoints answer `OTP_MODE_MISMATCH`, and in the other modes
  Firebase tokens are refused the same way.
