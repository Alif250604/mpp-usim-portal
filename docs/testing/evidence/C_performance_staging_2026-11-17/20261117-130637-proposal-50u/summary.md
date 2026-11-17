# Performance run: proposal

- Date: 2026-11-17 13:11 +08:00
- Target: https://localhost:8443
- Load: 50 concurrent users, ramp-up 60 s, hold 300 s
- Machine: Intel(R) Core(TM) i5-8365U CPU @ 1.60GHz, 15.8 GB RAM
- Targets (Table 5.2, to confirm): 95th percentile < 3000 ms, errors < 1 %
- **Result: meets both targets** (all measured requests together)

| Request | Samples | Errors % | Mean ms | Median ms | P90 ms | P95 ms | P99 ms | Req/s |
|---|---|---|---|---|---|---|---|---|
| Total | 2519 | 0.64 | 107 | 105 | 182 | 226 | 383 | 8.91 |
| P3 POST /proposals (with PDF) | 1249 | 0.80 | 162 | 143 | 221 | 282 | 460 | 4.49 |
| P3 GET /proposals/new | 1270 | 0.47 | 53 | 46 | 80 | 109 | 212 | 4.49 |

Full HTML report: report/index.html
