# Elite data-quality profile (aggregates only)

Source: `Elite_local`, read-only, 2026-12-05. No customer values were read or printed.

## Policies (`epgi_policy`, 24,835)
- State: approved 24,589 · draft 231 · to_approve 15. Only `approved` policies should be submitted.
- All rows have `pol_txn_type = new` (no endorsement or renewal rows yet).
- By `date_from` year: 2020: 24 · 2021: 12,858 · 2022: 1,021 · 2023: 844 · 2024: 1,098 · 2025: 1,201 · 2026: 7,789. The 2021 spike looks like a bulk import.
- By class (`product_category`): Motor 19,821 · Individual Family 2,349 · Fire 1,100 · General Accident 705 · Group Family 492 · Marine 255 · Engineering 80 · Agriculture 33. Motor is about 80%, so it is the right first slice.
- 10 insureds have 13–57 policies each (fleets or brokers). Client creation must be deduplicated per insured and not repeated per policy.

## Customer identity: the main risk
Of 22,586 distinct insured partners with policies:

| Field | Filled |
|---|---|
| NIN (`x_national_Id_number`) | 0.6% |
| BVN | 0.1% |
| CAC | 0% (all are `insured`, none are tagged as companies) |
| `identification_means` + number | about 10% (1,106 Voters Card, 921 National ID Card, 109+12 Driver's Licence, 95 Intl Passport) |
| date of birth | 13% |
| gender | 63% |
| email | 58% |
| phone | 99.6% |
| state | 12% |
| nationality | 18% |

- About 90% of customers have no identity document in Elite.
- National ID numbers are mostly 11 digits, which fits a NIN. Voters Card numbers vary in length (8–11).
- NAICOM's `createClient` accepts `nin`, `bvn`, `cacRegNo`, `birthday`, `gender`, `addressState`, `clientEmail` and `clientPhoneNo`. The collection does not say which are mandatory.
- Expect many clients to fail NAICOM validation, or to need a data-collection step, before they can be created. This is likely the main blocker for new-API submission. The pre-flight validator should flag missing fields without sending anything.

## Legacy upload failures (376 `not successful`)
Top causes: "Unexpected error. Cannot record policy" 169; auto phone/postcode invalid 41; engineer principal name missing 19; invalid policy type 15; phone or email invalid on fire, casualty and life (~60 combined). Most failures are data quality (phone, email, names), and the same checks will matter on the new API.

## Implications for the plan
1. The pre-flight validator comes first. It reports each policy's missing or invalid fields and its blockers, with no network call.
2. Phone, email and name format rules are shared by the old and new API, so they can be written once.
3. A "needs customer data" work queue in the UI for Operations, with missing fields listed per customer. This is a new item and depends on whether NAICOM requires NIN for all individuals.
4. Start with Motor, approved policies only, and resolve clients with `check-exist` (by NIN, then email or phone) before creating.

## Client pre-flight (Motor, approved policies; `php artisan naicom:preflight-clients`)
Rules come from the NAICOM collection: always addressState, clientType (I or C) and primaryCompany; individuals also need firstName, surname, birthday, gender and **nin**; corporates need cacRegNo and sector. All are blocking.

Result: of 18,916 insureds, 0 are ready. addressState and primaryCompany are blank for everyone until the code lists and our company code are set. After that, the real gaps are: no NIN 18,711 (99%), no birthday 18,257, no gender 8,656, corporate without CAC/sector 190, invalid phone 191, invalid email 4, no first name 9, malformed NIN 2.

UAT checks: login works; `check-exist` (body `{category, value}`, category EMAIL|PHONE|NIN|BVN|CAC) returns `{clientNo, unique}`.

Still needed: NAICOM code lists (NIGERIAN_STATES, GENDER, SECTOR, NATIONALITY) and our NAICOM company code (`NAICOM_COMPANY_CODE`). The code lists are on the portal, not in the Postman collection.

## UAT findings (2026-12-09)
- `POST v1/client` succeeded with clientType I, nin, birthday, addressState, primaryCompany. **gender is not required by the API** (the collection text says it is). Our company code is accepted. addressState `LA` was accepted (not confirmed against the NIGERIAN_STATES list).
- **NAICOM UAT stores a name, birthday and gender different from the ones we sent, for a NIN whose details the owner has confirmed as correct.** It appears to overwrite them from its own NIN lookup. This is being escalated to NAICOM by the project owner. Until NAICOM responds, do not rely on Elite names or dates of birth being preserved, and do not draw conclusions about registry matching from UAT.
- Create returns `regClientPin`; `check-exist` returns `{clientNo, unique}`; `client/search?nin=` returns the full record.
- Test client in UAT: regClientPin 260000037.

## Product mapping (UAT test products, portal export 2026-12-10)
UAT offers 10 test products: PR102 Group Life, PR103 Group Credit Life, PR418 Motor Third Party, PR419 Motor Comprehensive, PR420 Group Motor, PR421 Aviation, PR422 Marine Cargo, PR423 Marine Hull, PR424 Fire, PR425 Engineering.

Mapping is stored in `naicom_code_maps` (list `PRODUCT`, Elite `product_code` to NAICOM approval code). It is editable by IT in the admin panel under "NAICOM code maps". Production approval codes will differ.

Seeded for UAT (`php artisan db:seed --class=NaicomUatProductMapSeeder`):
- PR418 Third Party: 010101, 010201, 010401, 010403, 010501 (19,043 approved policies)
- PR419 Comprehensive: 010102, 010202, 010402, 010404, 010502 (647)

Open: 1 policy "Motor Third-party Fire & Theft (Private)" has no product_code; PR420 Group Motor has no Elite equivalent (fleets?). Non-motor products partly match (Fire, Engineering, Marine Cargo, Group Life). General Accident, Agriculture and Individual Family have no UAT product.

## Code lists review (`docs/NAICOM CODES DECEMBER.xlsx`, reviewed 2026-12-12)
Sheets: COUNTRIES (249), STATE CODES (544, of which Nigeria 38), TOWN CODES (1,293; Nigeria 778), VEHICLE BRANDS (321), VEHICLE MAKE (4,150; linked to brand), VEHICLE MODELS (40,785; linked to make and brand).

- State and town codes are formulas: the code is the text before " - " (Lagos is `LAG`, FCT is `FCT`). The test client was created with `LA`, which UAT accepted, so UAT does not validate state.
- The Nigeria state list contains a junk entry, `222 - NEW ONE`.
- A few vehicle names were turned into dates by Excel (4 cells in the brand and make sheets). Ask for a text-formatted export.
- NAICOM "brand" is the manufacturer (Elite's vehicle make) and NAICOM "make" is the model line (Elite's vehicle model).
- Exact-name matching of approved motor risks (21,570): brand 18,240 (85%), brand and make 12,087 (56%). The rest is free text ("TRICYCLE TVS", "Motorcycle", spelling variants; 627 distinct unmatched brand texts) and needs an alias table.
- Elite states: many duplicate records per state (e.g. several Abuja/FCT, Kano, Kaduna entries), some with city names (JOS). Map each Elite state code to a NAICOM code in `naicom_code_maps`. Only about 18% of insureds have a state.
- Elite motor risks: chassis number, year and risk name are filled on all of them; `usage` is empty on all; colour is filled on 588.

Not in the workbook: GENDER, SECTOR, CLIENT_TYPE, INTERMEDIARY_TYPE, vehicle type, vehicle usage, colour, cover scope, policy status, currency, premium frequency, product benefit codes, agent RIA / broker codes.

## Code import and matching (2026-12-12)
`php artisan naicom:sync-codes --workbook="docs/NAICOM CODES DECEMBER.xlsx" --currencies="docs/Currencies ....csv" --map`

Re-running replaces the NAICOM lists but never overwrites existing mappings. After importing:
- All 44 Elite Nigerian state records that were matched have a NAICOM code (0 to review). `JOS` is mapped to `PLA` (assumption: Jos entered as a state).
- Vehicle brands: 18,240 motor risks matched; 3,329 need review (admin panel, "NAICOM code maps", filter "Needs review").
- Vehicle usage is derived from product code (PRIVATE / COMMERCIAL). NAICOM's own usage codes are not yet known.
- Currencies: Elite uses NGN (24,566) and USD (23), both valid NAICOM codes, so no mapping is needed.
- Vehicle models (NAICOM "make") are not pre-matched; the motor mapper will match them per brand.
- The manual-entry screen rejects a NAICOM code that is not in the published list, because UAT does not validate state codes.

## Motor dry run (2026-12-12, `php artisan naicom:dry-run-motor`)
21,570 approved motor vehicles, nothing sent. None is ready. 11,377 have complete policy and vehicle data if customer gaps are ignored.

Errors by vehicle: no NIN 19,438; no state 19,313; no birthday 18,898; vehicle make (model line) unmapped 9,484; no gender 8,995; brand unmapped 3,330; broker business without broker code 2,269; corporate without CAC or sector 2,116; invalid registration 423 (mostly a chassis number in the name field); invalid phone 237.

Warnings on all vehicles (code lists not supplied): vehicle type, premium frequency, policy status, cover scope, benefit codes.

Assumptions in the payload, to confirm with NAICOM: one item per vehicle; sumAtRisk = vehicle sum insured; totalPeriodicPremium and totalPremiumExpectedCurrentYear = the vehicle's total premium; vehicleValue only sent for comprehensive.

`--save` with `--policy=` or `--limit=` stores payloads in the ledger as dry runs, visible in the admin panel. They are never sent.

## Customer-data queue widened to all classes (2026-12-14)
22,425 insureds with approved policies need data (7,222 with an unexpired policy). 18,904 hold a motor policy; 3,521 hold none.

## UAT motor direct upload test (2026-12-14)
Synthetic vehicle and policy, test identity only. Flow: `POST v1/batch/generate/POLICY_MOTOR` then `POST v2/policy/bulk/motor/{requestId}`. Recorded in the ledger (failed attempts, ids 6-10).

NAICOM's validation asked for these in turn: `policyMotor`, `benefitCode`, `premiumFrequency`, `coverScope`. With `MTP`, `7`, `TP`, status `A` and intermediaryType `D` it passed field validation and failed on **"Not enough money left in Brown Card Wallet"**. No policy was created.

Unverified values: premiumFrequency `7` (copied from a group life policy, meaning unknown), coverScope `TP` (a guess; NAICOM may not validate it). `MTP`, `A` and `D` were seen on UAT records. These are not seeded: enter confirmed values under "NAICOM code maps" (BENEFIT, COVER_SCOPE, PREMIUM_FREQUENCY). Until then the dry run reports them as errors.

## UAT fire upload test (2026-12-14)
`POST v2/policy/bulk/building` (one policy per call, no batch id), product PR424, synthetic building, test identity. Ledger ids 11-15, all failed, no policy created (checked by policy number).

- `assetBuilding.locationTown` is required (NAICOM town code; Lagos 654 used).
- Then HTTP 500 on every attempt: `not-null property references a null or transient value: ...PolicyBuildingEntity.buildingAssetNo`. The published schema has no such field. Tried it in `assetBuilding`, `policyBuilding`, `policy` and at top level, plus `assetNo`, `assetBuildingNo`, `buildingNo`; the server ignored all of them. **Blocked: needs NAICOM.**
- The Brown Card Wallet check seen on motor was not reached.
- No fire mapper has been built yet; this payload was written by hand.
- Retried with `buildingAssetNo = B1` in every location above (ledger id 16): same HTTP 500, no policy created. The value is not the problem; the server does not read the field.

## UAT marine cargo upload: SUCCESS (2026-12-14)
`POST v2/policy/bulk/marine-cargo` (one policy per call), PR422, synthetic shipment, test client. Ledger id 17.
Response `code 00`, `regPolicyNo 260000037*1` (client PIN plus a sequence), confirmed by `v1/policy/search?policyNo=`.

Accepted values: premiumFrequency `7`, policyStatus `A`, intermediaryType `D`, benefitCode `BASIC_BENEFIT`, coverScope `A`, `waterVesselAssetNo` `B1` (no registration needed), port names as free text. Acceptance does not show these are correct codes: confirm them before production.
No wallet check applied to marine cargo.

## UAT receipt test: UNCONFIRMED (2026-12-14)
`POST v1/batch/generate/RECEIPT` then `v2/policy/bulk/receipt/{requestId}` for `260000037*1` (ledger id 18, batch RCPT2, receiptPurpose `P` is a guess). HTTP 200 with `totalProcessed 1, totalSuccess 0, totalFail 0, largeData true`. The collection has no receipt search and no batch-status call, so the API cannot confirm it. Check the NAICOM portal. The ledger now marks such results `unconfirmed`, with no retry.

## UAT cargo + receipt with annual frequency (2026-12-14)
- The portal shows `7` as "7" and no receipt for `260000037*1`: the API appears to store free text for premiumFrequency without validating it. Our own code maps must hold the correct values.
- New cargo policy, `premiumFrequency "Annual"`, 12-month cover: accepted, `260000037*2` (ledger 19).
- Receipt against it (ledger 20, batch RCPT3): same result as before (processed 1, succeeded 0, failed 0). Check the portal.

## UAT group life upload: SUCCESS (2026-12-14)
`POST v2/policy/bulk/group-life`, PR102, benefit `GRL`, one member (the test identity, as both policyholder and member), frequency `Annual`, memberStatus `A`. Ledger 21, `regPolicyNo 260000037*3`, confirmed by policy search. Member records are not confirmed: check the portal. A corporate policyholder was not tested (no `sector` codes).

## UAT claim test: not recorded (2026-12-14)
`POST v1/batch/generate/CLAIM` then `v1/claim/bulk/{requestId}` against `260000037*2` (ledger 22, batch CL4). claimType `Partial` and claimCause `Accident` are guesses. HTTP 200, processed 1, succeeded 0, failed 0; `v1/claim/search` does not show it, and shows no claims at all for our account.

Pattern: every batch upload (`{requestId}` endpoints: receipts RCPT2/RCPT3, claim CL4) returns this and nothing appears. Single-call uploads (marine cargo, group life) succeed. Hypothesis: UAT batch processing is not completing, or it drops rows silently. Ask NAICOM.
