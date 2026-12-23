<?php
/** Extension boundary only. Implementations must execute real image analysis and return evidence.
 * No provider is activated, called or billed by this release. Metadata does not constitute visual analysis.
 */
interface ClubGroundVisualAnalysisProvider {
 public function capabilities(): array;
 /** Return status, actual provider/model/version, analysis timestamp, image hash, findings and confidence. */
 public function analyze(array $reference,array $site): array;
}
