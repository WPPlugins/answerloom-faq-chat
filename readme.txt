=== Answerloom FAQ Chat ===
Contributors: developdesign2026
Tags: faq, chatbot, chat, arabic, faq chat
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.16.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A chat assistant that answers your visitors from your own FAQs, in English and Arabic. No AI and no external service needed.

== Description ==

Answerloom FAQ Chat adds a chat button to your website. Visitors type a question, and the assistant answers from **your own published FAQs**. It never makes answers up.

Every conversation is saved in a log, so you can see what visitors ask and which questions still need an FAQ.

It works **without any AI service** and sends nothing to other websites. The built-in search understands English and Arabic, ignores small words, handles different word forms and uses your list of synonyms.

= Main features =

* **Answers only from your FAQs**, with "other ways to ask" for each question (other wordings or another language). Drafts and private FAQs are never used.
* **English and Arabic:** replies in the language of the question, full right-to-left support, Arabic normalisation (أ/إ/آ, ة/ه, ى/ي, Arabic digits).
* **Synonyms list:** "price" also finds FAQs about "tuition" or "مصروفات". A starter list is included.
* **Personal-data guard:** refuses questions about personal records ("my grades", "my payments", "معدلي") and questions containing an email address or an ID number. General questions such as "What are the tuition fees?" are still answered. All word lists can be edited.
* **Conversation log:** every conversation with its questions, answers and feedback. No IP addresses are stored; emails and long numbers are hidden; old conversations are deleted automatically (default 180 days).
* **Unanswered questions:** a to-do list of questions without an answer. "Create FAQ" fills in a new FAQ for you.
* **Content & test:** try questions as a visitor and see why an FAQ matched or not (tests are not logged).
* **Starter questions** and a welcome pop-up above the chat icon.
* **Appearance:** Light or Dark theme, five chat icons, icon size, a text label next to the icon, an attention effect, text size, left or right side.
* "Was this helpful?" buttons under every answer.

= Pro edition =

A Pro edition is available separately. It adds answers from pages and posts (with include/exclude options), the Contact Form 7 hand-off, optional AI services, reports, FAQ import/export, more themes and custom colors, shortcodes and full appearance options. This free plugin is complete on its own and has no time limit or locked features.

= Privacy =

* The plugin has no access to user accounts, orders or other records. It only reads your published FAQs.
* No IP addresses are stored. A one-way code is used to tell visitors apart and to limit questions per hour.
* The plugin adds a suggested text to **Settings → Privacy → Policy guide**.
* The plugin does not connect to any external service.

== Installation ==

1. Install and activate the plugin.
2. Click **Build the index now** in the notice at the top of the admin screen.
3. Add FAQs in **FAQ Assistant → FAQs**. Use "Other ways to ask" for other wordings or another language.
4. Try questions in **FAQ Assistant → Content & test**.
5. Adjust the texts, starter questions and look in **FAQ Assistant → Settings**.

== Frequently Asked Questions ==

= Does it need an AI service or an API key? =

No. The search works on your own server and sends nothing anywhere.

= Can it answer questions about a visitor's own account, grades or payments? =

No, by design. The plugin cannot read user records, and questions about personal records are politely refused.

= Why doesn't the assistant find my FAQ? =

Open **FAQ Assistant → Content & test** and type the visitor's question. You will see the search words, the best matches and the match percentage. Add the visitor's wording under "Other ways to ask", or add a synonym group in **Settings → Content**.

= Can I show the chat only on some pages? =

Yes: **Settings → General → Show the chat → Only on the pages chosen below**.

= What happens to my data when I delete the plugin? =

Deleting the plugin removes its tables (index and conversation log) and settings. Your FAQs are kept.

== Screenshots ==

1. The chat with an answer from an FAQ, and the "Did this answer your question?" buttons.
2. The welcome pop-up with starter questions above the chat icon.
3. An Arabic question answered right-to-left.
4. Conversations log and transcript.
5. Unanswered questions with "Create FAQ".
6. Settings → Appearance with the live preview.

== Changelog ==

= 1.16.4 =
* The text domain now matches the plugin slug, answerloom-faq-chat.
* The upgrade from versions before 1.15.0 and uninstall now touch only this plugin's own options.

= 1.16.3 =
* New name: Answerloom FAQ Chat (text domain answerloom-faq-chat). Settings, FAQs and conversation logs carry over unchanged.
* Delete confirmations moved from inline handlers into the admin script file.
* Removed an unused custom CSS setting.
* Marking an unanswered question as done from the FAQ editor now also checks the manage_options permission.

= 1.16.2 =
* Database queries of the admin lists use fixed table names and prepared values only.

= 1.16.1 =
* Admin scripts are now loaded as a file instead of inline code.
* More chat messages can be translated.

= 1.16.0 =
* The free edition now answers from FAQs only. Pages and posts, Contact Form 7, AI services, reports, FAQ import/export, shortcodes, extra themes and advanced appearance options are part of the Pro edition.
* "No answer" and "personal-data question" messages no longer mention a contact form.
* Settings and conversations are kept when switching between the free and Pro editions.

= 1.15.0 =
* Prepared for WordPress.org: the code prefix is now `sitefaq_` / `SITEFAQ_` (data from older versions is moved automatically on update).
* Removed the Google Fonts choices, so no visitor data is sent to Google.
* Added a suggested privacy-policy text.

= 1.11.0 =
* Synonyms list.

= 1.2.0 – 1.8.0 =
* Appearance options.

= 1.1.0 – 1.1.2 =
* Starter questions and welcome pop-up.

= 1.0.0 =
* First version.

== Upgrade Notice ==

= 1.16.0 =
The free edition now answers from FAQs only. Your settings, FAQs and conversation log are kept.
