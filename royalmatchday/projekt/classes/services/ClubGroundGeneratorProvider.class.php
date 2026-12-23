<?php
/** Server-installed adapters implement this contract. The reference HTTP bridge supplies transport only; no image model is bundled or enabled by default. */
interface ClubGroundGeneratorProvider {
 /** New building assets require architecture.production.analysis with a performed,
  * image-hash-bound provider receipt. The existing service binds it to the stored PNG.
  * A configured adapter, metadata hypothesis or placeholder is not completed production.
  */
 /** Must honor job.architecture_rules (individual analysis and evidence per building, aerial placement, direct image comparison before release; references before aesthetics; no generic modernization; site-specific identity across all levels, explicit uncertainty) and job.composition_rules: no automatic stadium centering, no geographic relocation for visual balance, camera separate from building coordinates. Must respect budget_cents, use job.id as remote idempotency key, bound network timeouts and report actual progress. Return scene OR object plus optional base64 PNG assets. */
 public function generate(array $job,array $references,callable $progress);
}
