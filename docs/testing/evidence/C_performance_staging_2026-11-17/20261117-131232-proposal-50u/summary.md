# Performance run: proposal

- Date: 2026-11-17 13:17 +08:00
- Target: https://localhost:8443
- Load: 50 concurrent users, ramp-up 60 s, hold 300 s
- Machine: Intel(R) Core(TM) i5-8365U CPU @ 1.60GHz, 15.8 GB RAM
- Targets (Table 5.2, to confirm): 95th percentile < 3000 ms, errors < 1 %
- **Result: meets both targets** (all measured requests together)

| Request | Samples | Errors % | Mean ms | Median ms | P90 ms | P95 ms | P99 ms | Req/s |
|---|---|---|---|---|---|---|---|---|
| Total | 2523 | 0.0 | 95 | 103 | 158 | 175 | 231 | 8.88 |
| P3 POST /proposals (with PDF) | 1249 | 0.0 | 144 | 139 | 175 | 198 | 266 | 4.47 |
| P3 GET /proposals/new | 1274 | 0.0 | 48 | 46 | 58 | 64 | 124 | 4.49 |

Full HTML report: report/index.html
