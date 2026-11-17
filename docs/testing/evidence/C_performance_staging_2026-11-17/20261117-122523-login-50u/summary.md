# Performance run: login

- Date: 2026-11-17 12:30 +08:00
- Target: https://localhost:8443
- Load: 50 concurrent users, ramp-up 60 s, hold 300 s
- Machine: Intel(R) Core(TM) i5-8365U CPU @ 1.60GHz, 15.8 GB RAM
- Targets (Table 5.2, to confirm): 95th percentile < 3000 ms, errors < 1 %
- **Result: meets both targets** (all measured requests together)

| Request | Samples | Errors % | Mean ms | Median ms | P90 ms | P95 ms | P99 ms | Req/s |
|---|---|---|---|---|---|---|---|---|
| P1 POST /login | 2930 | 0.0 | 518 | 450 | 710 | 905 | 1561 | 9.93 |
| Total | 5879 | 0.0 | 288 | 347 | 588 | 739 | 1326 | 19.76 |
| P1 GET /login | 2949 | 0.0 | 60 | 34 | 66 | 139 | 772 | 9.92 |

Full HTML report: report/index.html
