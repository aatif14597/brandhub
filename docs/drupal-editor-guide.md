# BrandHub Drupal Knowledge Base — One-Page Editor Guide

> **Module:** M3 Task 11 | **Site:** `http://localhost:8080`

## 1. Roles & Permissions
* **Content editor:** Creates `Product`, `Article`, and `FAQ` drafts and submits them for review. Cannot publish live.
* **Publisher:** Reviews `In review` items, publishes them to the live portal, or archives (unpublishes) outdated items.

## 2. How to Create & Submit Content (Editor)
1. Click **Content → Add content** and choose **Product**, **Article**, or **FAQ**.
2. Fill in **Title** (or **Question** for FAQs), **Summary** (shown on search cards), and **Body**.
3. Attach a **Hero Image** using the **Media library** button (images upload directly to S3).
4. Select a **Product** and one or more **Topics** (used as filters in the unified React portal).
5. At the bottom, leave **Save as** set to **Draft** while editing, or change it to **In review** when ready for approval, and click **Save**.
   * *Note:* Drafts and In-review items stay hidden from visitors and are **not** sent to the AWS portal.

## 3. How to Publish or Unpublish Content (Publisher)
1. Go to **Content** (`/admin/content`) and open an item marked **In review**.
2. Review the copy and click **Edit**.
3. Change **Change to** → **Published** and click **Save**.
   * Within 60 seconds, `brandhub_sync` pushes the item to AWS SQS and it appears in the React portal and `/search`.
4. To remove an item from the portal without deleting it, edit it and change state to **Archived** (unpublishes it and sends a `removed` event).

## 4. Useful Pages & Recovery
* **Products listing:** `/products`
* **Articles by topic:** `/articles`
* **FAQ accordion:** `/faqs`
* **Internal search:** `/search`
* **Disaster recovery re-sync (Admin CLI):** `drush brandhub:resync`
