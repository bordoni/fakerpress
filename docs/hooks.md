# FakerPress hooks

This page lists the public actions and filters in FakerPress, the arguments each one passes, and an example of how to use it. Add-ons and site code should use these hooks instead of calling plugin internals.

Before 1.0 the hooks marked **experimental** can change their arguments or their name. The rest have been stable since the version noted on each hook.

## Generation batch hooks

The two batch actions below were added in 0.13.0 and are experimental. They let you run code around a whole batch of generated items. The admin app splits large requests into batches, and every batch goes through them.

### `fakerpress.module.before_generate_batch`

Fires before a module generates the items of one batch.

| Argument | Type | Description |
| --- | --- | --- |
| `$module` | `Abstract_Module` | Module handling the batch. |
| `$run_id` | `string` | Identifier shared by the batches of one generation run. |
| `$params` | `array` | Request parameters for this batch. |

### `fakerpress.module.after_generate_batch`

Fires after a batch was generated. It does not fire when the module returns a `WP_Error`, for example when the requested quantity is below one, or when generating throws an error.

| Argument | Type | Description |
| --- | --- | --- |
| `$module` | `Abstract_Module` | Module that generated the batch. |
| `$run_id` | `string` | Same identifier the before hook received. |
| `$items` | `array` | IDs of the items generated in this batch. |
| `$params` | `array` | Request parameters for this batch. |

### Run IDs

FakerPress creates the run ID, a UUID version 7, on the first batch and returns it as `run_id` in the response. The admin app sends it back with every later batch, so all batches of one run share it. A request cannot choose its own ID: only the ID of an unfinished run that the same user started with the same generator is accepted.

Use the `$run_id` argument, not `$params['run_id']`, which is empty on the first batch. Items made in the run store the same value in the `_fakerpress_run_id` meta.

### Example: log every batch

```php
add_action(
	'fakerpress.module.before_generate_batch',
	function ( $module, $run_id, $params ) {
		error_log( sprintf( 'FakerPress %s: batch starting for run %s', $module::get_slug(), $run_id ) );
	},
	10,
	3
);

add_action(
	'fakerpress.module.after_generate_batch',
	function ( $module, $run_id, $items, $params ) {
		error_log( sprintf( 'FakerPress %s: %d items in run %s', $module::get_slug(), count( $items ), $run_id ) );
	},
	10,
	4
);
```

### Example: send the run ID with later batches

If you drive the REST API yourself, leave `run_id` out of the first batch and send the returned one with the next batches. This example uses an application password over HTTPS and sends the second batch of a run of 20:

```bash
curl -X POST https://example.com/wp-json/fakerpress/v1/posts/generate \
	-u 'admin:xxxx xxxx xxxx xxxx xxxx xxxx' \
	-H 'Content-Type: application/json' \
	-d '{"offset":15,"total":20,"run_id":"<run_id from the first response>"}'
```

## Item save hooks

These have existed since 0.6.0 and fire for every item a module saves, one item at a time.

| Hook | Type | Arguments |
| --- | --- | --- |
| `fakerpress.module.before_save` | action | `$reset` (bool), `$module` (Abstract_Module) |
| `fakerpress.module.after_save` | action | `$response` (int\|false\|WP_Error), `$reset` (bool), `$module` |
| `fakerpress.module.{$slug}.before_save` | action | `$reset` (bool), `$module` |
| `fakerpress.module.{$slug}.after_save` | action | `$response`, `$reset` (bool), `$module` |
| `fakerpress.module.save` | filter | `$response`, `$data` (array), `$reset`, `$module` |
| `fakerpress.module.{$slug}.save` | filter | `$response`, `$data` (array), `$reset`, `$module` |
| `fakerpress.module.reset_data` | filter | `$data` (array), `$module` |
| `fakerpress.module.{$slug}.reset_data` | filter | `$data` (array), `$module` |

`{$slug}` is one of `posts`, `users`, `terms`, `comments`, `attachments` or `meta`.

### Example: collect the IDs of generated posts

```php
add_action(
	'fakerpress.module.posts.after_save',
	function ( $response, $reset, $module ) {
		if ( is_int( $response ) ) {
			$generated   = get_transient( 'my_plugin_generated_posts' ) ?: [];
			$generated[] = $response;
			set_transient( 'my_plugin_generated_posts', $generated, HOUR_IN_SECONDS );
		}
	},
	10,
	3
);
```

### Example: tag a post after it is saved

`fakerpress.module.save` runs after the module wrote the item and changes the response the caller receives. Callers expect the item ID, so keep the type and return the value you received:

```php
add_filter(
	'fakerpress.module.posts.save',
	function ( $response, $data, $reset, $module ) {
		if ( is_int( $response ) ) {
			update_post_meta( $response, 'my_plugin_source', 'fakerpress' );
		}

		return $response;
	},
	10,
	4
);
```

## Erase hook

### `fakerpress.module.after_delete`

Added in 0.13.0 and experimental. Fires once for each item that was erased, right after WordPress deleted it. Items FakerPress did not generate are left alone and never fire it. An item the delete call could not remove does not fire it. It runs for posts, terms, comments, users and attachments, when erasing and when undoing a run.

On Multisite, `wp_delete_user()` removes the user from the current site and keeps the network account, so for the users module this hook does not mean the account was deleted everywhere.

| Argument | Type | Description |
| --- | --- | --- |
| `$module_slug` | `string` | Slug of the module that owned the item. |
| `$item_id` | `int` | ID of the erased item. |
| `$result` | `mixed` | Result returned by the WordPress delete function. It is always a truthy value when this fires. |

### Example: remove related data when faked posts are erased

```php
add_action(
	'fakerpress.module.after_delete',
	function ( $module_slug, $item_id, $result ) {
		if ( 'posts' !== $module_slug ) {
			return;
		}

		delete_post_meta( $item_id, 'my_plugin_extra_value' );
	},
	10,
	3
);
```

## Module registry hooks

| Hook | Type | Arguments |
| --- | --- | --- |
| `fakerpress.modules` | filter | `$modules` (array of `Abstract_Module` instances) |
| `fakerpress.module.flag` | filter | `$flag` (string), `$module_class` (string) |
| `fakerpress.module.{$slug}.flag` | filter | `$flag` (string), `$module_class` (string) |
| `fakerpress.module.dependencies` | filter | `$dependencies` (array), `$module` |
| `fakerpress.module.{$slug}.dependencies` | filter | `$dependencies` (array), `$module` |
| `fakerpress.module.provider_class` | filter | `$provider` (string or array), `$module` |
| `fakerpress.module.{$slug}.provider_class` | filter | `$provider` (string or array), `$module` |
| `fakerpress.module.{$slug}.amount_allowed` | filter | `$amount` (int, default 15), `$module` |

### Example: register a custom module

A module extends `FakerPress\Module\Abstract_Module`. Add an instance to the list to make it available to the admin app and the REST API:

```php
add_filter(
	'fakerpress.modules',
	function ( $modules ) {
		$modules[] = \FakerPress\make( My_Plugin_Event_Module::class );

		return $modules;
	}
);
```

### Example: allow more items per batch

```php
add_filter(
	'fakerpress.module.posts.amount_allowed',
	function ( $amount, $module ) {
		return 40;
	},
	10,
	2
);
```

## Generation detail filters

| Hook | Type | Arguments |
| --- | --- | --- |
| `fakerpress.module.generate.prevent_enclose_ping_meta` | filter | `$prevent` (bool, default true) |
| `fakerpress.module.meta.value` | filter | `$value`, `$meta_key` (string), `$type` (string), `$module` |
| `fakerpress.module.meta.{$meta_key}.value` | filter | `$value`, `$type` (string), `$module` |
| `fakerpress.module.attachment.download_url_timeout` | filter | `$timeout` (int, default 10), `$url` (string), `$post_parent_id` (int) |
| `fakerpress.posts.default_taxonomy` | filter | `$default_taxonomy` (string) |
| `fakerpress.posts.default_meta` | filter | `$default_meta` (array), `$post_type` (string) |
| `fakerpress/provider/WP_Post/tax_input.rates` | filter | `$rates` (array of taxonomy percentages) |
| `fakerpress/provider/WP_Post/tax_input.ranges` | filter | `$ranges` (array of taxonomy term ranges) |
| `fakerpress/date.get_intervals` | filter | `$intervals` (array with `id`, `text`, `min`, `max`) |

### Example: lower the chance of assigning categories to generated posts

```php
add_filter(
	'fakerpress/provider/WP_Post/tax_input.rates',
	function ( $rates ) {
		$rates['category'] = 25;

		return $rates;
	}
);
```

## REST API hooks

| Hook | Type | Arguments |
| --- | --- | --- |
| `fakerpress_rest_endpoint_classes` | filter | `$endpoint_classes` (array of class names) |

### Example: add an endpoint class

```php
add_filter(
	'fakerpress_rest_endpoint_classes',
	function ( $classes ) {
		$classes[] = My_Plugin_Events_Endpoint::class;

		return $classes;
	}
);
```

The endpoint class extends `FakerPress\REST\Abstract_Endpoint`. If it generates items through the batching trait, the batch hooks above run for it too.

## Admin hooks

| Hook | Type | Arguments |
| --- | --- | --- |
| `fakerpress.plugin_loaded` | action | none |
| `fakerpress.admin.views` | filter | `$views` (array of `Abstract_View` instances) |
| `fakerpress.admin.view.request` | action | `$view` |
| `fakerpress.admin.view.{$slug}.request` | action | `$view` |
| `fakerpress.admin.title_base` | filter | `$title` (string) |
| `fakerpress.messages.allowed_html` | filter | `$allowed_tags` (array) |

## Template hooks

The `FakerPress\Template` class loads view files and fires a pair of hooks around each one.

| Hook | Type | Arguments |
| --- | --- | --- |
| `fakerpress_template_context` | filter | `$context` (array), `$file` (string), `$name` (string), `$template` |
| `fakerpress_template_context_get` | filter | `$value`, `$index` (string), `$default`, `$is_local` (bool), `$template` |
| `fakerpress_template_plugin_path` | filter | `$path` (string), `$template` |
| `fakerpress_template_public_namespace` | filter | `$namespace` (string), `$template` |
| `fakerpress_template_public_path` | filter | `$path` (string), `$template` |
| `fakerpress_template_path_list` | filter | `$folders` (array), `$template` |
| `fakerpress_template_file` | filter | `$file` (string), `$name` (string), `$template` |
| `fakerpress_template_before_include` | action | `$file` (string), `$name` (string), `$template` |
| `fakerpress_template_before_include:{$hook_name}` | action | `$file` (string), `$name` (string), `$template` |
| `fakerpress_template_after_include` | action | `$file` (string), `$name` (string), `$template` |
| `fakerpress_template_after_include:{$hook_name}` | action | `$file` (string), `$name` (string), `$template` |
| `fakerpress_template_html` | filter | `$html` (string), `$file` (string), `$name` (string), `$template` |
| `fakerpress_template_html:{$hook_name}` | filter | `$html` (string), `$file` (string), `$name` (string), `$template` |

## Asset hooks

| Hook | Type | Arguments |
| --- | --- | --- |
| `fakerpress_asset_enqueue` | filter | `$enqueue` (bool), `$asset` |
| `fakerpress_asset_enqueue_{$slug}` | filter | `$enqueue` (bool), `$asset` |
| `fakerpress_asset_pre_register` | filter | `$asset` |
| `fakerpress_asset_resource_url` | filter | `$url` (string), `$resource` (string), `$asset` |
| `fakerpress_asset_version` | filter | `$version` (string), `$asset` |

## Other filters

| Hook | Type | Arguments |
| --- | --- | --- |
| `fakerpress_is_truthy_strings` | filter | `$truthy_strings` (array) |
| `fakerpress.fields` | filter | `$types` (array). Emitted by the legacy `FakerPress\Fields\Factory`, which is deprecated and scheduled for removal. Do not use in new code. |

## Deprecated hooks

`FakerPress\Field` and the files under `src/templates/fields/` are deprecated and scheduled for removal. The `fakerpress/fields/*` filters they fire are not listed here and should not be used by new code.
