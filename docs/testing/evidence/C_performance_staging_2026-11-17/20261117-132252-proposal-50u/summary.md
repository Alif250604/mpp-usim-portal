# Performance run: proposal

- Date: 2026-11-17 13:28 +08:00
- Target: https://localhost:8443
- Load: 50 concurrent users, ramp-up 60 s, hold 300 s
- Machine: Intel(R) Core(TM) i5-8365U CPU @ 1.60GHz, 15.8 GB RAM
- Targets (Table 5.2, to confirm): 95th percentile < 3000 ms, errors < 1 %
- **Result: meets both targets** (all measured requests together)

| Request | Samples | Errors % | Mean ms | Median ms | P90 ms | P95 ms | P99 ms | Req/s |
|---|---|---|---|---|---|---|---|---|
| Total | 2518 | 0.0 | 94 | 100 | 158 | 172 | 221 | 8.81 |
| P3 POST /proposals (with PDF) | 1246 | 0.0 | 143 | 138 | 172 | 192 | 235 | 4.45 |
| P3 GET /proposals/new | 1272 | 0.0 | 47 | 46 | 57 | 63 | 126 | 4.45 |

Full HTML report: report/index.html
