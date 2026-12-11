# Graph Report - dc-collage-app  (2026-12-11)

## Corpus Check
- 7 files · ~34,754 words
- Verdict: corpus is large enough that graph structure adds value.

## Summary
- 92 nodes · 100 edges · 8 communities (2 shown, 6 thin omitted)
- Extraction: 92% EXTRACTED · 8% INFERRED · 0% AMBIGUOUS · INFERRED: 8 edges (avg confidence: 0.8)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `5ddded83`
- Run `git rev-parse HEAD` and compare to check if the graph is stale.
- Run `graphify update .` after code changes (no API cost).

## Community Hubs (Navigation)
- DC_Collage_PWA
- DC_Collage_App
- DC_Collage_Profile
- WP_REST_Request
- make-luts.js
- WP_REST_Request
- CLAUDE.md

## God Nodes (most connected - your core abstractions)
1. `DC_Collage_App` - 35 edges
2. `DC_Collage_PWA` - 29 edges
3. `DC_Collage_Profile` - 22 edges
4. `graphify` - 1 edges
5. `fs` - 1 edges
6. `zlib` - 1 edges
7. `path` - 1 edges
8. `jobs` - 1 edges

## Surprising Connections (you probably didn't know these)
- None detected - all connections are within the same source files.

## Import Cycles
- None detected.

## Communities (8 total, 6 thin omitted)

### Community 4 - "make-luts.js"
Cohesion: 0.33
Nodes (4): fs, jobs, path, zlib

## Knowledge Gaps
- **5 isolated node(s):** `graphify`, `fs`, `zlib`, `path`, `jobs`
  These have ≤1 connection - possible missing edges or undocumented components.
- **6 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `DC_Collage_PWA` connect `DC_Collage_PWA` to `DC_Collage_App`, `DC_Collage_Profile`?**
  _High betweenness centrality (0.584) - this node is a cross-community bridge._
- **Why does `DC_Collage_App` connect `DC_Collage_App` to `DC_Collage_PWA`, `WP_REST_Request`?**
  _High betweenness centrality (0.476) - this node is a cross-community bridge._
- **Why does `DC_Collage_Profile` connect `DC_Collage_Profile` to `WP_REST_Request`?**
  _High betweenness centrality (0.376) - this node is a cross-community bridge._
- **Are the 5 inferred relationships involving `DC_Collage_App` (e.g. with `.app_url()` and `.ensure_pages()`) actually correct?**
  _`DC_Collage_App` has 5 INFERRED edges - model-reasoned connections that need verification._
- **Are the 3 inferred relationships involving `DC_Collage_PWA` (e.g. with `.maybe_render_app()` and `.um_pages_setup()`) actually correct?**
  _`DC_Collage_PWA` has 3 INFERRED edges - model-reasoned connections that need verification._
- **What connects `graphify`, `fs`, `zlib` to the rest of the system?**
  _5 weakly-connected nodes found - possible documentation gaps or missing edges._
- **Should `DC_Collage_PWA` be split into smaller, more focused modules?**
  _Cohesion score 0.07142857142857142 - nodes in this community are weakly interconnected._