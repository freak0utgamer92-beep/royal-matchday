<?php
/** Opt-in, server-installed, legally usable source adapters. Never enabled from untrusted URLs. */
interface ClubGroundReferenceSourceProvider {
 /** Return MediaWiki-compatible query.pages records with imageinfo/extmetadata and
  * a top-level _request_url containing the actual audited HTTPS search endpoint.
  * Enforce TLS, response limits and a bounded network timeout in the adapter.
  * Report HTTP 429/503 and Retry-After using ClubGroundResearchRetryException.
  * Called only for sources enabled by an administrator with an audited policy URL.
  * No provider may make paid requests without separately authorised server configuration.
  */
 public function search(array $source,array $site,string $query): array;
}
