# CSV and prepared catalogue review — 2026-11-06

25 CSV vehicle rows; 21 local prepared records; 5 exact name matches; 20 unmatched rows. This review uses an empty disposable database. The server may have additional matching records. No inventory was written.

Names are compared with case/punctuation/word-order normalization, keeping the year and every trim token. VIN is taken from `Our VIN` when present, otherwise `Original Vin`, per the dealer’s later instruction. Prices use only `final price`.

## Exact local matches

| Stock | CSV name | Price USD | Selected CSV VIN | Prepared source VIN |
|---|---|---:|---|---|
| HM00421 | 2025 Ram 1500 RHO Crew Cab 4x4 | $55,499 | 1C6SRFUP4SN713392 | 1C6SRFUP4SN713392 |
| HM00422 | 2024 Ford Ranger Raptor | $40,499 | 1FTER4LR9RLE42011 | 1FTER4LR9RLE42011 |
| HM00424 | 2024 Ford F-150 Raptor R | $79,999 | 1FTFW1RJ9RFB38480 | 1FTFW1RJ3RFA86232 |
| HM00425 | 2021 Chevrolet Silverado 1500 RST Black Widow 4x4 | $32,499 | 1GCUYEET4MZ128348 | 1GCUYEET4MZ128348 |
| HM00432 | 2021 Mercedes-AMG G63 | $98,999 | W1NYC7HJ9MX381515 | W1NYC7HJ9MX381515 |

These five proposed creations have 409 verified gallery images in total (all three WebP variants checked). The 2024 Ford F-150 Raptor R will use the CSV VIN; its source record and image manifest retain their original identity.

## CSV names without an exact local prepared match

| Stock | CSV name | Price USD | Selected CSV VIN |
|---|---|---:|---|
| HM00410 | 2018 Ford F-150 XLT 4x4 SuperCrew 5.0-Liter Coyote V8 | $20,999 | 1FTEW1E58JFC06874 |
| HM00411 | 2023 Ford F-150 XLT Roush 4x4 | $43,499 | 1FTFW1E53PKD78637 |
| HM00412 | 2020 Toyota Tacoma TRD Off-Road Double Cab 4x4 | $31,499 | 3TMCZ5AN3LM367986 |
| HM00413 | 2022 Toyota Tacoma TRD Off-Road Double Cab 4x4 | $30,999 | 3TYCZ5AN1NT059321 |
| HM00414 | 2023 Toyota Tundra TRD Pro | $45,499 | 5TFPC5DB4PX026469 |
| HM00415 | 2025 Ford F-150 Raptor | $60,500 | 1FTFW1RG7SFA59271 |
| HM00416 | 2026 Ram 1500 RHO Crew Cab 4x4 | $51,499 | 1C6SRFUP8TN363640 |
| HM00417 | 2025 Toyota Tacoma SR5 | $24,499 | 3TMKB5FN8SM042046 |
| HM00418 | 2026 Ford F-250 Super Duty XLT Tremor 4x4 | $45,499 | 1FT8W2BN6TED59818 |
| HM00419 | 2024 Tesla Cybertruck Cyberbeast | $67,499 | 7G2CEHEE2RA017876 |
| HM00420 | 2024 Ford F-150 Raptor | $51,499 | 1FTFW1RG4RFA34340 |
| HM00423 | 2025 Toyota Tacoma TRD Off-Road Double Cab 4x4 | $31,499 | 3TMLB5JN9SM096273 |
| HM00426 | 2024 GMC Sierra 2500 HD AT4X | $62,499 | 1GT49ZEY4RF433454 |
| HM00427 | 2023 Ford F-150 Raptor R | $79,499 | 1FTFW1RJ2PFC54567 |
| HM00428 | 2021 Ram 1500 TRX | $52,499 | 1C6SRFU94MN705104 |
| HM00429 | 2016 Lexus GX 460 | $15,999 | JTJBM7FX3G5140628 |
| HM00430 | 2019 Lexus LX 570 | $38,499 | JTJHY7AX7K4294389 |
| HM00431 | 2023 Tesla Model Y Performance | $22,499 | 7SAYGDEF9PF767184 |
| HM00433 | 2022 Cadillac Escalade 4WD Sport Platinum | $47,499 | 1GYS4GKL9NR145564 |
| HM00434 | 2023 Tesla Model Y Long Range AWD | $22,499 | 7SAYGDEE1PF830317 |

The 2018 Ford F-150 row has different VIN columns: Original Vin `1FTEW1E58JFC40376`, Our VIN `1FTEW1E58JFC06874`. The selected value is `1FTEW1E58JFC06874`.

Examples of related local names that are intentionally not substituted:

- CSV `2024 Ford F-150 Raptor`; prepared `2023 Ford F-150 Raptor`.
- CSV `2021 Ram 1500 TRX`; prepared `2023 Ram 1500 TRX`.
- CSV `2023 Tesla Model Y Performance`; prepared `2024 Tesla Model Y Performance`.
- CSV `2022 Cadillac Escalade 4WD Sport Platinum`; prepared `2021 Cadillac Escalade Sport Platinum 4WD`.
- CSV `2024 Tesla Cybertruck Cyberbeast`; prepared `2024 Tesla Cybertruck Foundation Series` and `2024 Tesla Cybertruck`.

Resolve missing matches using the server database or the correct prepared records. Any deliberate mapping across different years/trims requires an explicit reviewed mapping before import. Do not rename or repurpose an unrelated car automatically.

Run the full server dry-run first. With these local inputs alone, a full-batch write is blocked by the 20 conflicts; one reviewed exact row can be selected with `--vehicle` after its own dry-run. See [server instructions](selective-wheels-csv-sync.md).
