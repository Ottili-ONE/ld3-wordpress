# Bridges

A bridge lets LD3 use another WordPress plugin through that plugin's own functions. The connector brings three: `seo`, `events-calendar` and `siteorigin`. Any plugin can add its own.

## Adding a bridge

```php
add_action( 'ld3_connector_register_bridges', function ( $registry ) {
	$registry->add( new My_Shop_Bridge() );
} );

class My_Shop_Bridge extends Ottili\LD3\Connector\Bridge\Bridge {
	public function id(): string { return 'my-shop'; }           // lowercase, digits, dashes; never change it
	public function label(): string { return 'My Shop'; }
	public function kind(): string { return 'commerce'; }
	public function is_active(): bool { return class_exists( 'My_Shop' ); }

	public function actions(): array {
		return array(
			'set-price' => array(
				'label'      => 'Change the price of a product',
				'writes'     => true,
				'args'       => array(
					'product_id' => array( 'type' => 'integer', 'required' => true ),
					'price'      => array( 'type' => 'number', 'minimum' => 0, 'required' => true ),
				),
				'permission' => fn( array $args ) => current_user_can( 'edit_post', $args['product_id'] ),
				'callback'   => fn( array $args ) => array( 'price' => My_Shop::set_price( $args['product_id'], $args['price'] ) ),
			),
		);
	}
}
```

Declare the class only when the connector is loaded, for example inside the action.

The connector checks before your callback runs:

1. The bridge is switched on (LD3 → Plugins) and `is_active()` is true.
2. The arguments match `args` (JSON schema, as in `register_rest_route()`). Unknown arguments are refused.
3. `permission` returns `true`. An action without `permission` never runs.

Return an array or a `WP_Error`. An exception becomes a plain error message; its text stays on the website.

Optional: `description()`, `version()`, and `problem()`, a sentence for the administrator when the bridge cannot do its work although the plugin is active.

## Calling a bridge

| Route | Answer |
| --- | --- |
| `GET /wp-json/ld3/v1/bridges` | Every bridge with its state and its actions, including the argument schema |
| `POST /wp-json/ld3/v1/bridges/{bridge}/{action}` | What the callback returned (a value that is not an array comes as `{ "result": … }`); the body holds the arguments |

LD3 itself uses only the SEO bridge so far, through `GET /ld3/v1/seo/providers` and `PUT /ld3/v1/posts/{id}/seo`. The general door is there for what comes next.
