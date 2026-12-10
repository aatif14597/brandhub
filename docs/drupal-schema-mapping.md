# Drupal -> BrandHub Unified Content Schema Mapping (M1)

> **Track 3 Reference:** Section 3 Unified Content Schema (pp. 7–8) & Module M1 (p. 13)  
> **Owner:** Role C (Drupal & PHP Developer)

This contract defines how Drupal `Product`, `Article`, and `FAQ` nodes map to the BrandHub unified JSON document pushed to AWS (`content.changed`) and consumed by the React portal (`M6`).

## 1. Content Types & Taxonomies

| Drupal Bundle | Unified `type` | Fields Used |
| :--- | :--- | :--- |
| `product` (`Product`) | `product` | `title`, `body`, `field_summary`, `field_hero_image`, `field_product` |
| `article` (`Article`) | `article` | `title`, `body`, `field_summary`, `field_hero_image`, `field_product`, `field_topics` |
| `faq` (`FAQ`) | `faq` | `title` (Question), `body` (Answer), `field_summary`, `field_product`, `field_topics` |

* **Taxonomies:** `product` (single product association) and `topic` (multi-value topic tags).

---

## 2. Field Mapping Table

| Unified Field | Type | Drupal Source | Missing / Fallback Rule |
| :--- | :--- | :--- | :--- |
| `id` | `string` | `"dr:" . $node->id()` | Required on every saved node (e.g., `dr:45`) |
| `source` | `string` | Constant `"drupal"` | Always `"drupal"` |
| `type` | `string` | `$node->bundle()` | Only `product`, `article`, `faq` are synced |
| `title` | `string` | `$node->getTitle()` | Required by Drupal node |
| `summary` | `string` | `$node->get('field_summary')->value` | Fallback to first 160 chars of `plainText` |
| `bodyHtml` | `string` | Rendered/filtered `body->value` | Empty string `""` if `body` is empty |
| `plainText` | `string` | `strip_tags()` + collapsed whitespace from `bodyHtml` | Empty string `""` if `bodyHtml` is empty |
| `tags` | `string[]` | Referenced term names from `field_topics` | Empty array `[]` if none selected |
| `product` | `string \| null` | Referenced term name from `field_product` | `null` if no product is selected |
| `author` | `string` | `$node->getOwner()->getDisplayName()` | `"BrandHub Team"` if author account is missing |
| `heroImage` | `string \| null` | Public/CDN image URL from `field_hero_image` (`Media: Image`) | `null` for `faq` or when no image is attached |
| `publishedAt` | `string` (ISO-8601) | First published timestamp (`$node->getCreatedTime()` / moderation transition) | Fallback to `$node->getCreatedTime()` |
| `updatedAt` | `string` (ISO-8601) | `$node->getChangedTime()` formatted as ISO-8601 UTC | Always present |
| `version` | `integer` | `(int) $node->getRevisionId()` | Always present; used for DynamoDB ordering |
| `hash` | `string` | `hash('sha256', json_encode(canonicalFields))` | Computed before sending to SQS |
| `status` | `string` | `"published"` or `"removed"` | Drafts are ignored; unpublish/delete sends `"removed"` |
| `schemaVersion` | `string` | Constant `"1.0"` | Always `"1.0"` |

---

## 3. Moderation & Claim-Check Rules

1. **Moderation Filtering (M3):**
   * Saving a `Draft` or `In review` revision sends **nothing** to SQS.
   * Transitioning to `Published` (or editing an already-published node) sends `status: "published"`.
   * Unpublishing (`Published` -> `Draft`/archived) or deleting a published node sends `status: "removed"`.
2. **Claim-Check Pattern (Section 3 & M3):**
   * If the serialized `content.changed` payload exceeds **200 KB**, `brandhub_sync` uploads the full body to S3 and sends an S3 pointer (`claimCheckKey`) inside the SQS message.
