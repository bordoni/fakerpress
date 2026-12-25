=== FakerPress ===
Contributors:      bordoni
Tags:              generator, dummy content, lorem ipsum, testing, developer
Requires at least: 6.6
Tested up to:      7.2
Requires PHP:      8.1
Stable tag:        0.12.2
License:           GPLv2 or later
License URI:       http://www.gnu.org/licenses/gpl-2.0.html
Donate link:       https://fakerpress.com/r/sponsor

FakerPress is a clean way to generate fake and dummy content to your WordPress, great for developers who need testing

== Description ==

When creating a new theme or plugin, you always need to create a custom data set to test whether it's working as expected - or not. As developers ourselves, we've run into this problem quite often.

The goal of FakerPress is to fill this gap, offering a solution for both developers and WordPress users.

> **Note: This plugin requires WordPress 6.6 and PHP 8.1 or higher to be activated.**

[**Check out our GitHub Repository**](https://fakerpress.com/r/github)

---

= Components Included =

* Posts
* Custom Post Types
* Meta Data
* Featured Image
* Users
* Tags
* Categories
* Comments
* Custom Comment Types
* Attachments

= Create Dummy Content =

During the development process, a WordPress developer will often need to fill up an empty theme or test site with placeholder content. Doing so manually can be time consuming. FakerPress allows you to speed up this process.

= Random Featured Images =

FakerPress creates randomly generated attachments as Featured Images for your WordPress test content.

= Random Meta Information =

FakerPress enables you to generate custom placeholder meta information for Posts, Attachments, Users, Terms, and Comments with 20 types of data.

= Delete Generated Content =

Right after generating, **Undo** next to the result deletes what that run made. After testing is complete, you can delete all the content FakerPress generated from **FakerPress > Settings**. It is erased in batches, with a progress bar. Items FakerPress cannot confirm it generated, and generated posts with comments it did not create, are kept, and the page says how many.

= Randomized HTML =

When creating placeholder posts, FakerPress creates randomized HTML to allow you to catch bugs that an XML import may not.

= Include Images in HTML =

FakerPress also allows you to output images to your HTML tests, enabling testing for placeholder media.

= Comments with Browser Data =

Generated comments include a random browser user agent, like the ones WordPress stores with the comments of real visitors.

= Generate Random Terms =

FakerPress includes custom settings to determine the quantity and type of terms generated for test content. The plugin then handles randomization to generate terms within those parameters for tailored test data.

= Random User Profiles =

Manually generated data for test profiles might not catch edge cases. With FakerPress, randomized data fills up relevant fields with randomized information for more robust testing.

= Names and Addresses in Ten Languages =

Every generator has a Locale field. Names, addresses, companies and phone numbers can be generated in English, French, German, Spanish, Portuguese (Brazil), Italian, Dutch, Japanese, Chinese (Simplified) or Russian. Japanese, Chinese and Russian need the PHP `intl` extension. Titles and body text stay Lorem Ipsum.

= Scramble Real Users =

The **FakerPress > Scramble** page replaces the names, emails and author slugs of the existing users on a copy of a site with fake ones, up to 500 users at a time. It also clears their websites and biographies, logs them out, and replaces the name and email and clears the website, IP address and browser on the comments they wrote while logged in. Your own account, users FakerPress generated, usernames, passwords and data stored by other plugins are not changed, and a username can still contain a real name. Scrambling cannot be undone: run it on a copy, never on the live site.

= Run Tracking =

Every item created by one click on Generate stores the same run ID in its `_fakerpress_run_id` meta, so you can tell which items were made together. The last 50 runs are kept in the `fakerpress_recent_runs` option, with the generator, the number of items, and when each run started and finished.

= View and Undo a Run =

When Generate finishes, **View in list** opens the WordPress list of posts, media, users, comments or terms filtered to what that run made. **Undo** permanently deletes only that run, after showing how many items of each type it made. What FakerPress can tell the rest of the site uses is kept, with the reason: posts with other comments, images and terms something else uses, pages in a menu or set as the homepage, and users who own content. It cannot tell when a plugin stores only the ID of an image or a page under a name that does not say so, such as a custom field called "headshot", or the ID of a page inside a group of settings. Undoing is for administrators.

= Who Can Generate =

Only administrators can generate content by default. They can open the generators to other roles under **FakerPress > Settings**; each generator still asks for its own capability, such as `create_users` for users.

= REST API =

Every generator has a REST endpoint, which creates large amounts of content in batches. The OpenAPI specification is at `/wp-json/fakerpress/v1/docs/openapi`, for users who can generate.

= Generate Attachments =

Create image attachments with the dimensions you choose, from Placehold.co or Lorem Picsum, with optional alt text, captions, and descriptions. The caption always credits the source, and Lorem Picsum images name the Unsplash photographer when it is known.

= Types of Meta Included =

* Attachment
* WP_Query
* Number
* Elements
* Letter
* Words
* Text
* HTML
* Lexify
* Asciify
* Regexify
* Person
* Geo Information
* Company
* Date
* TimeZone
* Email
* Domain
* IP
* Browser User Agent

= Languages =

To translate FakerPress into your language, please visit the project in [GlotPress](https://translate.wordpress.org/projects/wp-plugins/fakerpress/). You can find additional support and best practices through your [locale's Translation Team](https://make.wordpress.org/polyglots/teams/).

= See room for improvement? =

Great! There are several ways you can get involved to help make FakerPress better:

1. **Report Bugs:** If you find a bug, error, or other problem, please report it! You can do this by [creating a new topic](https://wordpress.org/support/plugin/fakerpress) in the plugin forum. Once a developer can verify the bug by reproducing it, they will create an official bug report in GitHub where the bug will be worked on.
2. **Suggest New Features:** Have an awesome idea? Please share it! Simply [create a new topic](https://wordpress.org/support/plugin/fakerpress) in the plugin forum to express your thoughts on why the feature should be included and get a discussion going around your idea.
3. **Issue Pull Requests:** If you're a developer, the easiest way to get involved is to help out on [issues already reported](https://github.com/bordoni/fakerpress/issues) in GitHub. Be sure to check out the [contributing guide](https://github.com/bordoni/fakerpress/blob/main/contributing.md) for developers.

Thank you for wanting to make FakerPress better for everyone! [We salute you](https://www.youtube.com/watch?v=8fPf6L0XNvM).

== Frequently Asked Questions ==

= What is FakerPress? =

FakerPress is a plugin that creates placeholder content on WordPress sites. Geared towards developers, FakerPress is designed to help anyone use dummy content to test their WordPress website via randomly generated data such as posts, pages, images, and comments.

= What kind of content can FakerPress create? =

FakerPress can generate the following types of content:

* Posts, including pages
* Attachments (images)
* Comments
* Terms, including tags and categories
* Users

= Can I customize the placeholder content from FakerPress? =

Yes. There are a number of settings you can customize and change when generating placeholder content with FakerPress.

With FakerPress, each type of content is generated individually on its own page under the FakerPress menu in your WordPress Dashboard. Each type of content includes options for how many items you would like to generate, as well as related customizations. Each one also has a Locale field and custom meta rules. For example:

* Attachments: When generating attachment data, you can select the date range, image provider ([Placehold.co](https://placehold.co/) and [Lorem Picsum](https://picsum.photos/)), as well as the height and width or aspect ratio of the image. You can also assign images to parent posts and ask FakerPress to generate captions, alt text, and image descriptions.
* Comments: You can choose which post types receive the comments, how many are generated, their dates and length, and whether HTML should be included in the sample comments, including specific HTML tags.
* Posts: Posts generated by FakerPress include options for the quantity of posts, the desired date range, and post type. FakerPress allows you to choose the post size (in paragraphs), HTML tags, image provider, and the post excerpt size. You can also set the authors, parent posts, taxonomy terms and comment status, and turn HTML off.
* Terms: Terms allow you to generate tags, categories, and terms of other public taxonomies by quantity, name size, and taxonomy.
* Users: FakerPress will generate randomized users on your site, based on quantity and user roles. You can also add user descriptions, which includes settings for the length of the description, as well as HTML.

= Where does the dummy data come from? =

FakerPress pulls from a handful of sources, primarily leveraging data from the PHP Library called [Faker](https://fakerphp.org/). Faker uses a random number generator to select the data used for posts, terms, and all text-based data. For attachments, FakerPress pulls images from two sources: [Lorem Picsum](https://picsum.photos/) and [Placehold.co](https://placehold.co/).

= Does FakerPress use AI to generate faked data? =

No, though there are plans to add as an optional feature in the future.

= How can I remove FakerPress-generated content? =

When finished with testing, you can remove the content generated by FakerPress on the **FakerPress > Settings** page in your WordPress Dashboard. Type the phrase shown there, confirm, and wait for the progress bar to finish. Back up your database and uploads first: erasing cannot be undone.

= Where can I report a bug or request a feature? =

You can report any issues or feature requests via the [WordPress Plugin Forums](https://wordpress.org/support/plugin/fakerpress/) or via [GitHub](https://github.com/bordoni/fakerpress).

= How can I get support? =

For help with or questions about FakerPress, visit the [WordPress Plugin Forums](https://wordpress.org/support/plugin/fakerpress/).

== Changelog ==

Older versions are listed in [CHANGELOG.md](https://github.com/bordoni/fakerpress/blob/main/CHANGELOG.md).

= 0.13.0 &mdash; TBD =

* Removed - All code deprecated in 0.11.0 is now removed. The classes, methods and hooks listed below are gone; nothing calls them inside FakerPress anymore. Add-ons that use them need the replacements listed at the end.
* Removed - Class `FakerPress\Field`, with all its methods and properties: `__construct()`, `output()`, `build()`, `parse()`, `wrapper()`, `start_table()`, `end_table()`, `start_container()`, `end_container()`, `start_wrap()`, `end_wrap()`, `label()`, `actions()`, `description()`, `name()`, `id()`, `is_valid_type()`, `get_meta_types()`, the type builders `type_input()`, `type_button()`, `type_number()`, `type_text()`, `type_hidden()`, `type_date()`, `type_heading()`, `type_radio()`, `type_checkbox()`, `type_dropdown()`, `type_range()`, `type_taxonomy()`, `type_meta()`, `type_raw()`, `type_interval()`, the `plugin` constant and the `$valid_types` and `$default_container` properties.
* Removed - Classes `FakerPress\Fields\Factory` (`register()`, `make()`, `get_all_types()`, `get_field_class_for_type()`, `is_valid_field_config()`), `FakerPress\Fields\Field_Interface` (all its method contracts), `FakerPress\Fields\Field_Abstract` (`set_id()`, `get_id()`, `get_html_id()`, `get_slug()`, `get_setting()`, `get_settings()`, `get_template()`, `set_priority()`, `get_priority()`, `get_html()`, `generate_random_id()`, `init()`, `set_init_flag()`, `is_init()`, `get_children()`, `find_children()`, `add_children()`, `remove_children()`, `sort_children()`, `get_parent()`, `set_parent()`), `FakerPress\Fields\Fieldset_Field`, and `FakerPress\Fields\Raw_Field` (`init()`, `set_raw_html()`, `get_raw_html()`), and the 12 templates under `src/templates/fields/`.
* Removed - Filters `fakerpress.fields`, and `fakerpress/fields/field-output-{$type}`, `fakerpress/fields/field-start_table`, `fakerpress/fields/field-end_table`, `fakerpress/fields/field-start_container`, `fakerpress/fields/field-end_container`, `fakerpress/fields/field-start_wrap`, `fakerpress/fields/field-end_wrap`, `fakerpress/fields/field-label`, `fakerpress/fields/field-actions`, `fakerpress/fields/field-description`, `fakerpress/fields/valid_types`, `fakerpress/fields/field`, `fakerpress/fields/container`, `fakerpress/fields/field-{$type}`, `fakerpress/fields/container-{$type}` and `fakerpress/fields/meta_types`. The raw/fieldset instances of `fakerpress_template_before_include`, `fakerpress_template_after_include` and `fakerpress_template_html` no longer fire.
* Removed - `FakerPress\Ajax::search_terms()`, its `wp_ajax_fakerpress.select2-search_terms` action and its `fakerpress-select2-search_terms` nonce. Use the REST endpoint `/fakerpress/v1/terms/search` instead. `Ajax::query_posts()` and `Ajax::search_authors()` are unchanged.
* Removed - `FakerPress\REST\Controller::ensure_rest_routes()` and the `FakerPress\REST\Abstract_Endpoint` helpers `validate_parameter_type()`, `sanitize_parameter()`, `sanitize_array_parameter()` and `sanitize_object_parameter()`. Routes register once on `rest_api_init`, and `validate_request()`/`sanitize_request()` already use `rest_validate_value_from_schema()` and `rest_sanitize_value_from_schema()`; subclasses that overrode those protected helpers need the same switch. Add-ons calling any of the removed classes, methods or hooks need these REST replacements.

= 0.12.2 &mdash; 25 of December 2026 =

* Feature - See and undo what a run made. When Generate finishes, or stops halfway, the result links to the WordPress lists of posts, media, users, comments and terms filtered to that run, and administrators get an Undo button that permanently deletes only that run, in batches. It keeps what it can tell the rest of the site uses and says why: posts with comments from outside the run, images and terms something else uses, pages in a menu or set as the homepage, anything something else is nested under, and users who own content. The new `GET /fakerpress/v1/runs/items` and `POST /fakerpress/v1/runs/undo` routes do the same for any run ID. Props @faisalahammad [[#121](https://github.com/bordoni/fakerpress/issues/121)]
* Tweak - A generate request that stops with an error returns the `run_id` of what it already saved. [[#121](https://github.com/bordoni/fakerpress/issues/121)]
* Tweak - A malformed image URL is refused with a clear error before anything is downloaded. Props @faisalahammad [[#332](https://github.com/bordoni/fakerpress/pull/332)]
* Fix - Deleting a generated post also removes it from terms its post type does not support, such as a tag on a page. WordPress left those behind. [[#121](https://github.com/bordoni/fakerpress/issues/121)]
* Fix - Generated users no longer get an email address that an account with a different login already uses, such as a scrambled user. Props @faisalahammad [[#292](https://github.com/bordoni/fakerpress/pull/292)]
* Fix - Generated WooCommerce products are saved with the simple product type when none is configured, so WooCommerce's product type filter finds them. Props @faisalahammad [[#295](https://github.com/bordoni/fakerpress/pull/295)]
* Fix - Generated posts follow their post type: comments and pings stay closed when it does not support them, and pings follow the Comment Status you pick instead of being random. Props @faisalahammad [[#296](https://github.com/bordoni/fakerpress/pull/296)]

= 0.12.1 &mdash; 17 of December 2026 =

* Feature - Erasing faked data runs in batches over the REST API, so a site with thousands of generated items no longer times out halfway. The Settings page shows a progress bar and says how many items were erased, kept or could not be erased, and why. Erasing needs `manage_options`, whatever "Who can generate" is set to. The new `GET /fakerpress/v1/erase/status` and `POST /fakerpress/v1/erase` routes replace the old erase form, which is gone. Props @faisalahammad [[#285](https://github.com/bordoni/fakerpress/pull/285)]
* Feature - Every item one Generate click creates, attachments made along the way included, stores the same run ID in the `_fakerpress_run_id` meta. The ID is a UUID v7 the server picks, and the generate endpoints return it as `run_id`. The last 50 runs are listed, with their generator, item and batch counts and start and finish times, in the `fakerpress_recent_runs` option, which is not autoloaded. The new `POST /fakerpress/v1/runs/finish` route closes a run. Props @faisalahammad [[#288](https://github.com/bordoni/fakerpress/pull/288)]
* Feature - Deleting FakerPress from the Plugins screen now removes its options on every site of the network: its settings, "Who can generate", the list of runs and the progress of the term update below. Generated content keeps its flags and run IDs, so it can still be erased after reinstalling, and the old list of generated terms stays while it lists any. A site where another copy of FakerPress is active keeps its options. Props @faisalahammad [[#287](https://github.com/bordoni/fakerpress/pull/287)]
* Tweak - Generated terms are flagged with the `fakerpress_flag` term meta, like posts, users and comments, instead of in the `fakerpress.module_flag.terms` option that was loaded on every page and rewritten with every term. After updating, the terms on that list are flagged 100 at a time, each time an administrator opens an admin page, and the list then stops being loaded on every page. It is kept for now, and Erase reads both. Props @faisalahammad [[#286](https://github.com/bordoni/fakerpress/pull/286)]

= 0.12.0 &mdash; 9 of December 2026 =

* Security - Generators check the values they write to the meta keys that name an attachment's files, give a user access or are printed as HTML. A generated attachment keeps the file records its own upload made, and on other posts those paths have to stay inside the uploads folder. Roles and user levels follow the same rule as the Roles field, and sessions and application passwords need the capability WordPress asks for. Users who cannot post unfiltered HTML get the same cleaning as post content on the embed cache, the user profile text fields and the `html` meta type. Every other meta key and value is written as generated, arrays included, except the `_fakerpress_*` keys FakerPress keeps its own records under. Reported by Wordfence.
* Security - A meta value that is not saved does not fail the request: the generate REST endpoints list it in the new `meta_skipped` field of the response, with the reason, and the generate button shows it. The new `fakerpress.module.meta.value_refused` action fires for each one.
* Security - Before a generated attachment is deleted, FakerPress checks that the files it records are the ones its own upload made, and leaves on disk any file that is not.
* Security - The Posts generator no longer accepts the `attachment` post type: attachments are generated by the Attachments generator. FakerPress also checks that the file records of a generated attachment stay inside the uploads folder.
* Security - New setting under FakerPress > Settings, "Who can generate": the capability needed to open the generators and use the generate REST endpoints, on top of each generator's own. It is `manage_options` (administrators) by default and only administrators can change it. The new `fakerpress.rest.access_capability` filter receives the setting and has the last word. The `wp_query` meta type asks for the same capability, and only picks posts the user can read.
* Security - The posts and attachments generate endpoints only create what the user could create by hand: post types they can publish, their own name as author unless they can edit others' posts, and parent posts they can edit. Generated attachments belong to the user who generates them instead of user 1.
* Security - The Terms generator only creates terms in public taxonomies whose terms the user can manage, and the Comments generator only comments on public post types that take comments. Generated HTML only uses the tags FakerPress knows, and generated comments are filtered the way WordPress filters a comment the user writes. A comment that cannot be saved reports a plain error instead of the database's message.
* Security - Only the page address decides whether an admin screen is a FakerPress page, and the admin scripts and page settings are only loaded for users who can open that page.
* Security - Erase only deletes users, comments and terms FakerPress can confirm it generated, and never the account running it. The ones it cannot confirm are kept and listed.
* Security - The REST API specification (`/fakerpress/v1/docs/openapi`) is only available to users who can generate.
* Security - The plugin's PHP files no longer run when requested directly.
* Security - Attachments are created from JPEG, PNG, GIF, WebP and AVIF downloads only, and an SVG is named as an unsupported type on every PHP version. Each download goes through WordPress's safe HTTP request, the temporary file is always removed, and on a multisite network the site's upload space applies.
* Tweak - The new `fakerpress.module.meta.is_key_allowed` filter receives the meta key and the value about to be saved. It can refuse a meta key, or allow a value one of the checks refused.
* Tweak - When a generate request names something you can't use (a post type, taxonomy, author or parent post), FakerPress leaves it out, generates the rest and lists what it left out: in a notice next to the result in the admin, and under `warnings` in the REST response. A request with no usable post type, taxonomy or parent left is refused with an error that lists each item and why; when no named author can be used, the content goes to the current user.
* Tweak - The generate REST endpoints check the shape of sizes and meta rules, and refuse a malformed value with an error that names the field.
* Tweak - A meta rule weight above 100 counts as 100.
* Tweak - Scramble also clears a user's website and biography, ends their sessions, drops a pending email change and scrambles the comments they wrote while logged in. Users scrambled by 0.11.0 are scrambled once more.
* Tweak - Removed the legacy field assets (Select2, qs, `fields.js`, `module.js` and their styles), the `fakerpress.admin.enqueue_legacy_assets` filter and the posted generator forms. Generating goes through the REST API only.
* Tweak - Removed the unused `post_password()` formatters from the `WP_Post` and `WP_Attachment` providers. Add-ons that called them need another way to set a password.
* Tweak - The code deprecated in 0.11.0 that this release kept (the legacy field classes, the `fakerpress.fields` filter, the AJAX term search, `ensure_rest_routes()` and the REST parameter helpers) was scheduled for removal in 0.13. See the 0.13.0 entry for the full list.
* Fix - Meta keys and values that contain backslashes are saved as written.
* Fix - Erase recognizes the links and images in posts generated by older releases again on WordPress 7.2, which sorts the attributes of a tag when it saves a post.
* Fix - Loading FakerPress on PHP 8.6 no longer logs "Declaring class constant called 'namespace' is deprecated". The `FakerPress\REST\Controller::NAMESPACE` constant is now `REST_NAMESPACE`; add-ons that read the old constant should call `FakerPress\REST\Controller::get_namespace()` instead. Reported by vee on the WordPress.org forums. [[#316](https://github.com/bordoni/fakerpress/pull/316)]

= 0.11.0 &mdash; 7 of December 2026 =

* Feature - A Locale field on every generation form and a `locale` REST parameter generate names, addresses, companies and phone numbers in one of ten languages. Props @faisalahammad [[#232](https://github.com/bordoni/fakerpress/pull/232)]
* Feature - New FakerPress > Scramble page replaces the names, emails and author slugs of existing users with realistic fake ones, so a copy of a site can be demoed without exposing them. Logins, passwords, the account running it and users FakerPress generated are left alone, and no email goes to the old addresses. Props @faisalahammad [[#231](https://github.com/bordoni/fakerpress/pull/231)]
* Security - The legacy generate forms require the same capabilities as the REST API, such as `create_users` to generate users. [[#275](https://github.com/bordoni/fakerpress/pull/275)]
* Fix - A FakerPress admin URL with an unknown view shows a 404 page instead of a critical error. [[#275](https://github.com/bordoni/fakerpress/pull/275)]
* Fix - Generated comment author emails and URLs keep their last character. [[#275](https://github.com/bordoni/fakerpress/pull/275)]
* Fix - The legacy generate forms use the posted quantity again. [[#275](https://github.com/bordoni/fakerpress/pull/275)]
* Fix - Deleting FakerPress users works outside wp-admin, such as over REST or WP-CLI. [[#275](https://github.com/bordoni/fakerpress/pull/275)]
* Fix - Translations load from the plugin's own `languages` folder. [[#275](https://github.com/bordoni/fakerpress/pull/275)]
* Fix - The Changelog page, which opens from the version link in the admin footer, lists the changes again instead of coming up empty. [[#310](https://github.com/bordoni/fakerpress/pull/310)]
* Fix - REST routes are registered once, and the module flag filters receive the module class that asked. [[#275](https://github.com/bordoni/fakerpress/pull/275)]
* Fix - Items that fail to save while generating are now reported, with the reason, next to the ones that were generated (in the REST response and on the admin pages), instead of going missing silently. An error thrown while generating becomes an error response instead of a fatal error, and term and comment counts are updated once per batch. [[#281](https://github.com/bordoni/fakerpress/pull/281)]
* Fix - Erasing faked data now covers generated attachments on their own, files and trashed ones included, and the Settings page reports how many items of each type were erased or could not be, instead of always saying everything is gone. Only items FakerPress flagged are erased. [[#276](https://github.com/bordoni/fakerpress/pull/276)]
* Fix - Erasing faked data keeps generated posts that have comments not marked as generated by FakerPress, so comments people wrote are no longer deleted with them, and the Settings page says how many items were kept and why. Comments generated before 0.9.0 were never marked: delete those permanently first to erase their posts. Trashed generated posts are erased too. [[#301](https://github.com/bordoni/fakerpress/pull/301)]
* Fix - Erasing faked data no longer deletes posts, pages and uploads FakerPress did not generate. Versions before 0.9.0 marked generated comments in the wrong place, which could mark your own content with the same ID as generated. Items that only have that mark are now kept, and the Settings page says how many. Posts generated before 0.11.0 whose title or text was changed, that have no text, or that contain HTML FakerPress does not write, and images generated before 0.5.0, are kept too: delete those yourself. [[#304](https://github.com/bordoni/fakerpress/pull/304)]
* Fix - Erasing faked data also removes the notes FakerPress generated, which WordPress 6.9 and later leave out of comment lists by default. Notes people wrote stay, and so do the generated posts they are on. Props @faisalahammad [[#308](https://github.com/bordoni/fakerpress/pull/308)]
* Fix - Generated terms that could not be deleted, such as the default category or terms of a deactivated plugin's taxonomy, stay on the list, so erasing faked data again can remove them. [[#302](https://github.com/bordoni/fakerpress/pull/302)]
* Fix - The generate REST endpoints accept every list argument as an array or a comma-separated string, and answer invalid input with a 400 error that names the field instead of a server error. [[#278](https://github.com/bordoni/fakerpress/pull/278)]
* Fix - Posts taxonomy rules and attachment `width` and `height` are validated over REST, so a malformed one gets a 400 that names the field instead of a server error or a PHP warning. A size with only a `min` or a `max` is now exactly that size. [[#289](https://github.com/bordoni/fakerpress/pull/289)]
* Tweak - FakerPress admin pages no longer load the legacy jQuery UI, Select2 and field scripts the React pages replaced. Add-ons that still need them can turn them back on with the `fakerpress.admin.enqueue_legacy_assets` filter. Props @faisalahammad [[#273](https://github.com/bordoni/fakerpress/pull/273)]
* Tweak - The legacy field classes (`FakerPress\Field` and `FakerPress\Fields\*`), the `fakerpress.fields` filter, the AJAX term search and the legacy form handlers are deprecated and now raise notices; the field templates are marked deprecated too. All of them will be removed in 0.12. The field factory no longer starts with the plugin, so `fakerpress.fields` only runs when something asks the factory for field types. Props @faisalahammad [[#273](https://github.com/bordoni/fakerpress/pull/273)]
* Tweak - The REST API documentation declares OpenAPI 3.1, and the request schemas keep every JSON Schema rule their arguments declare, list required arguments on the object and give `examples`. [[#289](https://github.com/bordoni/fakerpress/pull/289)]
* Deprecated - `FakerPress\REST\Controller::ensure_rest_routes()` does nothing and will be removed in 0.12. [[#275](https://github.com/bordoni/fakerpress/pull/275)]
* Deprecated - `validate_parameter_type()`, `sanitize_parameter()`, `sanitize_array_parameter()` and `sanitize_object_parameter()` in `FakerPress\REST\Abstract_Endpoint` are no longer used and will be removed in 0.12; use `rest_validate_value_from_schema()` and `rest_sanitize_value_from_schema()`. [[#289](https://github.com/bordoni/fakerpress/pull/289)]

= 0.10.3 &mdash; 29 of November 2026 =

* Security - Admin search endpoints now require the FakerPress admin capability and return only the fields the pickers use. [[#270](https://github.com/bordoni/fakerpress/pull/270)]
* Fix - The post and author pickers on the Posts and Attachments pages list matching posts and users by name again. [[#270](https://github.com/bordoni/fakerpress/pull/270)]

= 0.10.2 &mdash; 14 of November 2026 =

* Tweak - Buttons, select menus, checkboxes, switches, accordion headers and the dialog close button on the FakerPress admin pages show the pointer cursor on hover. [[#255](https://github.com/bordoni/fakerpress/pull/255)]

= 0.10.1 &mdash; 10 of November 2026 =

* Fix - Erasing faked data from FakerPress > Settings works again, instead of stopping on "The link you followed has expired." [[#252](https://github.com/bordoni/fakerpress/pull/252)]

= 0.10.0 &mdash; 18 of October 2026 =

* Feature - Rebuild every FakerPress admin page (Posts, Users, Terms, Comments, Attachments and Settings) in React with Tailwind CSS v4 and shadcn/ui, on top of the REST API; the Taxonomy and Meta Field Rules keep the familiar numbered, label-left layout and every meta type, including Date. [[#187](https://github.com/bordoni/fakerpress/pull/187)]
* Fix - Meta Field Rules on generated attachments are now generated like on every other module, instead of each rule being stored raw under a numeric meta key. [[#187](https://github.com/bordoni/fakerpress/pull/187)]
* Fix - Attachment meta rules that pick Placehold.co (half of the default featured-image rule on Posts) no longer store an error; Placehold.co images are requested as PNG, and a failed image leaves the meta empty. [[#187](https://github.com/bordoni/fakerpress/pull/187)]
* Fix - User generation no longer comes up one short when a generated website URL is longer than the 100 characters WordPress allows. [[#187](https://github.com/bordoni/fakerpress/pull/187)]
* Fix - The Users generator accepts a boolean `use_html` from the REST API (the `on` value still works). [[#187](https://github.com/bordoni/fakerpress/pull/187)]
* Tests - Add Jest coverage for the admin, REST payload tests for every generate endpoint, and build the JS before WPUnit in CI. [[#187](https://github.com/bordoni/fakerpress/pull/187)]
* Tweak - Format the JavaScript and TypeScript sources with Prettier; no behaviour change. [[#235](https://github.com/bordoni/fakerpress/pull/235)]
* Tweak - Clear every JavaScript lint and TypeScript error: WordPress package types, the `@fp` import alias in ESLint, the zod v4 meta-rule schema, `…` in translated strings, and `let`/`const` in the legacy jQuery scripts. [[#236](https://github.com/bordoni/fakerpress/pull/236)]
* Tweak - Clear every stylelint error in the admin styles with a Tailwind v4 aware config; the compiled CSS is unchanged apart from dropping obsolete `-moz-` gradients and empty rules. [[#237](https://github.com/bordoni/fakerpress/pull/237)]
* Tweak - PHPCS skips the public hook names, the namespaced Faker formatter names and the generated readme data, each with a documented reason. [[#238](https://github.com/bordoni/fakerpress/pull/238)]
* Fix - The text provider's sentences, paragraphs and text no longer fatal on PHP 8 (`join()` argument order); the post search verifies its nonce before reading the request; template output is escaped, and batch success messages are translatable. [[#239](https://github.com/bordoni/fakerpress/pull/239)]
* Tweak - Document every class, method and template to the WordPress coding standards, and correct docblocks that contradicted the code. [[#240](https://github.com/bordoni/fakerpress/pull/240)]
* Tests - CI runs the Jest suite and a TypeScript check, and lints JS and CSS in separate steps, so one failure never hides another. [[#241](https://github.com/bordoni/fakerpress/pull/241)]
* Tweak - Update the Composer dev dependencies with open security advisories (Composer, Guzzle, PSR-7, Symfony, Flysystem, PHP_CodeSniffer, PHPCSUtils and WPCS). [[#242](https://github.com/bordoni/fakerpress/pull/242)]
* Tweak - FakerPress now requires WordPress 6.6 or later, the first version that ships the React JSX runtime the new admin loads. Older sites would load blank admin pages, so WordPress now refuses to install this update or activate the plugin there. [[#245](https://github.com/bordoni/fakerpress/pull/245)]
* Tweak - Leave the Jest tests and mocks and the TypeScript, shadcn/ui and slic configs out of the plugin zip. [[#246](https://github.com/bordoni/fakerpress/pull/246)]
* Tweak - Update the JavaScript dependencies within their current ranges in `bun.lock`, which covers every open Dependabot update (axios, express, lodash, node-forge, picomatch, PostCSS and more), and pin TypeScript 5 for the type check. [[#247](https://github.com/bordoni/fakerpress/pull/247)]
* Feature - The result of a run now sits on the Generate button: progress and elapsed time while it works, then what was generated and how long it took, or what went wrong. View details opens every generated item with its summary, edit and view links, plus an Advanced view with each item's full data and the raw request and response. [[#248](https://github.com/bordoni/fakerpress/pull/248)]
* Fix - Generate errors from the REST API show their message instead of "An unknown error occurred.", and links from batched runs no longer overwrite each other. [[#248](https://github.com/bordoni/fakerpress/pull/248)]

= 0.9.2 &mdash; 20 of July 2026 =

* Fix - Silence the `Using null as an array offset is deprecated` PHP 8.1+ notices logged from WordPress core's `Requests/Iri.php` when fetching external images; the Attachment module now routes `download_url()` and the Lorem Picsum metadata request through helpers that suppress the core deprecation and restore the previous error-reporting level. [[#230](https://github.com/bordoni/fakerpress/pull/230)]
* Fix - Bulk user generation now honours the selected role instead of always assigning Subscriber; the Users endpoint prefers the admin form's plural `roles` value over the singular `role` alias's default, and the User module falls back to the site's configured default role when none is requested. [[#229](https://github.com/bordoni/fakerpress/pull/229)]
* Fix - "Erase faked data" now deletes generated categories and other terms; `Term::fetch()`/`delete()` were reading the singular `fakerpress.module_flag.term` option while generation wrote the plural `fakerpress.module_flag.terms`, so no terms were ever collected for deletion. [[#228](https://github.com/bordoni/fakerpress/pull/228)]
* Fix - Generate terms in the selected taxonomy again; the Terms endpoint no longer lets the singular `taxonomy` alias's `category` default overwrite the admin form's plural `taxonomies` value, so choosing Tags now creates tags instead of categories. [[#227](https://github.com/bordoni/fakerpress/pull/227)]
* Fix - Stop the `explode(): Passing null to parameter #2` PHP 8.1+ deprecation when generating posts with a sparse payload; the `Post` module now defaults every splittable request value (comment status, author, post types, HTML tags, post parent, image origins) to an empty string before splitting. [[#224](https://github.com/bordoni/fakerpress/pull/224)]
* Fix - Resolve the fatal error on WordPress 7.0 when generating attachments (`Call to undefined function FakerPress\Module\media_handle_sideload()`); WordPress 7.0 preloads `wp-admin/includes/file.php`, so the single `download_url()` guard skipped `media.php`. Each admin include is now guarded by the function it actually provides. [[#221](https://github.com/bordoni/fakerpress/pull/221)]

= 0.9.1 &mdash; 22 of May 2026 =

* Fix - Restore date-type meta generation by importing the `Chronos` class in the `WP_Meta` provider; calling `meta_type_date` no longer fatals with `Class "FakerPress\Provider\Chronos" not found`. [[#209](https://github.com/bordoni/fakerpress/pull/209)]
* Fix - Honour the selected post type(s) on the Posts generator; the admin form's plural `post_types` value is no longer silently overwritten by the singular alias's default of `post`. [[#210](https://github.com/bordoni/fakerpress/pull/210)]
* Fix - Suppress the `Undefined property: stdClass::$terms` warning emitted by `WP_Post::tax_input` under PHP 8.x when the taxonomy config does not include a `terms` key.
* Tweak - REST endpoint `POST /fakerpress/v1/posts/generate` now documents `post_types` (array or comma-separated string) as the canonical parameter; the existing `post_type` singular alias is preserved for backwards compatibility.
* Tests - Add regression coverage for `meta_type_date`, sparse `tax_input` configs, and every shape of `post_types` payload (CSV, array, singular alias, plural-wins-over-default).

= 0.9.0 &mdash; 9 of March 2026 =

* Feature - Complete REST API implementation replacing legacy AJAX system
* Feature - Add comprehensive REST API endpoints for all modules (Posts, Users, Terms, Comments, Attachments)
* Feature - Implement attachment generation with support for multiple image providers (Placehold.co, Lorem Picsum)
* Feature - Add batching support for large data generation requests
* Feature - Include OpenAPI documentation at `/wp-json/fakerpress/v1/docs`
* Feature - Add attachment admin interface with customizable image dimensions and content options
* Feature - Include automatic attribution for all generated images (Lorem Picsum credits Unsplash photographers, Placehold.co credited in captions)
* Enhancement - Modernize JavaScript to ES6 with proper module structure
* Enhancement - Implement proper REST authentication with wp_rest nonce verification
* Enhancement - Add standardized error handling and validation across all endpoints
* Enhancement - Support for generating alt text, captions, and descriptions for attachments
* Fix - Ensure PNG format for placeholder images to avoid SVG compatibility issues
* Fix - Fix JavaScript errors with missing field validation
* Fix - Correct dropdown population for non-multiple select fields
* Fix - Translate REST API parameter names to module format for Posts (`post_type`), Terms (`taxonomy`), Users (`role`), and Comments (`comment_status`)
* Fix - Allow `post_status` parameter to be passed through REST API instead of hardcoding to `publish`
* Fix - Map REST `comment_status` values (`hold`, `approve`, `spam`, `trash`) to WordPress `comment_approved` format
* Fix - Prevent null `$metas` foreach crash in Term module when no meta is provided via REST API
* Fix - Handle null `name_size` in Term module to use provider default instead of generating empty term names
* Fix - Write mock image body to temp file in Attachment tests to support `download_url()` stream mode
* Fix - Pass DI container to Controller constructor in filter test to prevent `ArgumentCountError`
* Tweak - Improve parse_request methods across all modules with better type safety
* Tweak - Add internationalization support for JavaScript files
* Tweak - Replace font icon with SVG icon for WordPress admin menu

= 0.8.0 &mdash; 20 of May 2025 =

* Version - Update dependency `cakephp/chronos` to `3.1.0`
* Version - Update PHP min version to `8.1+`
* Fix - Resolve PHP `8.4+` problems specially arounnd incompatibility with Chronos and notices.

= 0.7.2 &mdash; 18 of May 2025 =

* Fix - Resolve all fatals related to compatibility with version of Faker `1.24+`.
* Fix - Resolve some incompatibilities with WP Script build tools.

== Upgrade Notice ==

= 0.12.0 =
Security release. Generating is now limited to administrators by default; to let other roles generate, change "Who can generate" under FakerPress > Settings.
