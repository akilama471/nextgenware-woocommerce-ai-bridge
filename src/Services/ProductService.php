<?php
/**
 * Shared Product business logic service.
 *
 * @package Nextgenware\WooCommerceAiBridge\Services
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Services;

/**
 * Provides product catalog, category, related product, and review operations.
 */
final class ProductService {
	private WooCommerceContext $context;

	public function __construct( WooCommerceContext $context ) {
		$this->context = $context;
	}

	/**
	 * Search published WooCommerce products.
	 *
	 * @param array<string, mixed> $params Search filters and pagination.
	 * @return array<string, mixed>
	 */
	public function search_products( array $params ): array {
		$page     = max( 1, (int) ( $params['page'] ?? 1 ) );
		$per_page = min( 50, max( 1, (int) ( $params['per_page'] ?? 10 ) ) );

		$allowed_orderby = array( 'date', 'id', 'title', 'price', 'popularity', 'rating', 'menu_order' );
		$orderby         = isset( $params['orderby'] ) ? sanitize_key( (string) $params['orderby'] ) : 'date';
		if ( ! in_array( $orderby, $allowed_orderby, true ) ) {
			$orderby = 'date';
		}

		$order = strtoupper( (string) ( $params['order'] ?? 'DESC' ) );
		if ( ! in_array( $order, array( 'ASC', 'DESC' ), true ) ) {
			$order = 'DESC';
		}

		$args = array(
			'status'   => 'publish',
			'limit'    => $per_page,
			'page'     => $page,
			'orderby'  => $orderby,
			'order'    => $order,
			'paginate' => true,
		);

		if ( ! empty( $params['query'] ) ) {
			$args['s'] = sanitize_text_field( (string) $params['query'] );
		}

		if ( ! empty( $params['category'] ) ) {
			$args['category'] = array( sanitize_title( (string) $params['category'] ) );
		}

		if ( isset( $params['in_stock'] ) ) {
			$args['stock_status'] = filter_var( $params['in_stock'], FILTER_VALIDATE_BOOLEAN ) ? 'instock' : 'outofstock';
		}

		$min_price = isset( $params['min_price'] ) && '' !== $params['min_price'] ? (float) $params['min_price'] : null;
		$max_price = isset( $params['max_price'] ) && '' !== $params['max_price'] ? (float) $params['max_price'] : null;

		if ( null !== $min_price && $min_price < 0 ) {
			throw new ServiceException( 'invalid_price_filter', 'min_price cannot be negative.', 400 );
		}
		if ( null !== $max_price && $max_price < 0 ) {
			throw new ServiceException( 'invalid_price_filter', 'max_price cannot be negative.', 400 );
		}
		if ( null !== $min_price && null !== $max_price && $min_price > $max_price ) {
			throw new ServiceException( 'invalid_price_filter', 'min_price cannot exceed max_price.', 400 );
		}

		$has_price_filter = ( null !== $min_price || null !== $max_price );
		if ( $has_price_filter ) {
			$args['limit']    = -1;
			$args['page']     = 1;
			$args['paginate'] = false;
		}

		$result = $this->context->get_products( $args );

		// Handle both paginated object { products, total, max_num_pages } and plain array.
		if ( isset( $result['products'] ) && is_array( $result['products'] ) ) {
			$raw_products = $result['products'];
			$total        = (int) ( $result['total'] ?? count( $raw_products ) );
			$total_pages  = (int) ( $result['max_num_pages'] ?? 1 );
		} else {
			$raw_products = $result;
			$total        = count( $raw_products );
			$total_pages  = 1;
		}

		$matched = array();
		foreach ( $raw_products as $product ) {
			if ( ! is_object( $product ) ) {
				continue;
			}
			$price = (float) $product->get_price();
			if ( null !== $min_price && $price < $min_price ) {
				continue;
			}
			if ( null !== $max_price && $price > $max_price ) {
				continue;
			}
			$matched[] = $this->format_product_summary( $product );
		}

		if ( $has_price_filter ) {
			$total       = count( $matched );
			$total_pages = max( 1, (int) ceil( $total / $per_page ) );
			$items       = array_slice( $matched, ( $page - 1 ) * $per_page, $per_page );
		} else {
			$items = $matched;
		}

		return array(
			'items'       => $items,
			'page'        => $page,
			'per_page'    => $per_page,
			'total'       => $total,
			'total_pages' => $total_pages,
			'currency'    => $this->context->get_currency(),
		);
	}

	/**
	 * Retrieve detailed information for a single published product.
	 *
	 * @return array<string, mixed>
	 */
	public function get_product_details( int $product_id ): array {
		$product = $this->require_published_product( $product_id );

		$image_id  = (int) $product->get_image_id();
		$image_url = $image_id > 0 && function_exists( 'wp_get_attachment_image_url' )
			? (string) wp_get_attachment_image_url( $image_id, 'full' )
			: '';

		$categories = array();
		if ( function_exists( 'get_the_terms' ) ) {
			$terms = get_the_terms( $product->get_id(), 'product_cat' );
			if ( is_array( $terms ) ) {
				foreach ( $terms as $term ) {
					$categories[] = array(
						'id'   => (int) $term->term_id,
						'name' => (string) $term->name,
						'slug' => (string) $term->slug,
					);
				}
			}
		}

		$attributes = array();
		foreach ( (array) $product->get_attributes() as $attr_key => $attribute ) {
			if ( is_object( $attribute ) && method_exists( $attribute, 'get_name' ) ) {
				$attr_name = (string) $attribute->get_name();
				if ( method_exists( $attribute, 'is_taxonomy' ) && $attribute->is_taxonomy() && function_exists( 'wc_get_product_terms' ) ) {
					$options = array_values( (array) wc_get_product_terms( $product->get_id(), $attr_name, array( 'fields' => 'names' ) ) );
				} else {
					$options = method_exists( $attribute, 'get_options' ) ? array_values( (array) $attribute->get_options() ) : array();
				}
				$attributes[] = array(
					'name'      => $attr_name,
					'options'   => $options,
					'variation' => method_exists( $attribute, 'get_variation' ) ? (bool) $attribute->get_variation() : false,
				);
			} else {
				$attributes[] = array(
					'name'      => (string) $attr_key,
					'options'   => is_array( $attribute ) ? array_values( $attribute ) : array( (string) $attribute ),
					'variation' => false,
				);
			}
		}

		return array_merge(
			$this->format_product_summary( $product ),
			array(
				'description'       => wp_strip_all_tags( (string) $product->get_description() ),
				'short_description' => wp_strip_all_tags( (string) $product->get_short_description() ),
				'image_url'         => $image_url,
				'categories'        => $categories,
				'attributes'        => $attributes,
				'average_rating'    => (float) $product->get_average_rating(),
				'review_count'      => (int) $product->get_review_count(),
				'purchasable'       => (bool) $product->is_purchasable(),
				'manage_stock'      => (bool) $product->get_manage_stock(),
				'stock_quantity'    => $product->get_stock_quantity(),
			)
		);
	}

	/**
	 * Retrieve variations for a variable product.
	 *
	 * @return array<string, mixed>
	 */
	public function get_product_variations( int $product_id ): array {
		$product = $this->require_published_product( $product_id );

		if ( 'variable' !== $product->get_type() || ! method_exists( $product, 'get_children' ) ) {
			return array(
				'product_id' => $product->get_id(),
				'type'       => (string) $product->get_type(),
				'variations' => array(),
			);
		}

		$variations = array();
		foreach ( (array) $product->get_children() as $variation_id ) {
			$variation = $this->context->get_product( (int) $variation_id );
			if ( ! is_object( $variation ) ) {
				continue;
			}

			$variations[] = array(
				'id'             => (int) $variation->get_id(),
				'sku'            => (string) $variation->get_sku(),
				'price'          => $this->context->format_decimal( (string) $variation->get_price() ),
				'regular_price'  => $this->context->format_decimal( (string) $variation->get_regular_price() ),
				'sale_price'     => '' !== (string) $variation->get_sale_price()
					? $this->context->format_decimal( (string) $variation->get_sale_price() )
					: null,
				'in_stock'       => (bool) $variation->is_in_stock(),
				'stock_status'   => (string) $variation->get_stock_status(),
				'stock_quantity' => $variation->get_stock_quantity(),
				'purchasable'    => (bool) $variation->is_purchasable(),
				'attributes'     => method_exists( $variation, 'get_variation_attributes' )
					? (array) $variation->get_variation_attributes()
					: array(),
			);
		}

		return array(
			'product_id' => $product->get_id(),
			'type'       => 'variable',
			'currency'   => $this->context->get_currency(),
			'variations' => $variations,
		);
	}

	/**
	 * Retrieve WooCommerce product categories.
	 *
	 * @param array<string, mixed> $params Category filter and pagination options.
	 * @return array<string, mixed>
	 */
	public function get_product_categories( array $params = array() ): array {
		$page     = max( 1, (int) ( $params['page'] ?? 1 ) );
		$per_page = min( 100, max( 1, (int) ( $params['per_page'] ?? 20 ) ) );

		$args = array(
			'hide_empty' => isset( $params['hide_empty'] ) ? filter_var( $params['hide_empty'], FILTER_VALIDATE_BOOLEAN ) : true,
			'number'     => $per_page,
			'offset'     => ( $page - 1 ) * $per_page,
			'orderby'    => 'name',
			'order'      => 'ASC',
		);

		if ( isset( $params['parent'] ) ) {
			$args['parent'] = max( 0, (int) $params['parent'] );
		}

		if ( ! empty( $params['search'] ) ) {
			$args['search'] = sanitize_text_field( (string) $params['search'] );
		}

		$terms = $this->context->get_product_categories( $args );
		if ( ! is_array( $terms ) ) {
			throw new ServiceException( 'category_query_failed', 'Unable to load product categories.', 500 );
		}

		$categories = array();
		foreach ( $terms as $term ) {
			if ( ! is_object( $term ) ) {
				continue;
			}
			$categories[] = array(
				'id'          => (int) $term->term_id,
				'name'        => (string) $term->name,
				'slug'        => (string) $term->slug,
				'parent'      => (int) $term->parent,
				'count'       => (int) $term->count,
				'description' => wp_strip_all_tags( (string) ( $term->description ?? '' ) ),
			);
		}

		return array(
			'items'    => $categories,
			'page'     => $page,
			'per_page' => $per_page,
		);
	}

	/**
	 * Retrieve related products for a given product ID.
	 *
	 * @return array<string, mixed>
	 */
	public function get_related_products( int $product_id, int $limit = 5 ): array {
		$this->require_published_product( $product_id );
		$limit = min( 20, max( 1, $limit ) );

		$related_ids = $this->context->get_related_product_ids( $product_id, $limit );
		$items       = array();

		foreach ( $related_ids as $related_id ) {
			$related = $this->context->get_product( (int) $related_id );
			if ( is_object( $related ) && 'publish' === $related->get_status() ) {
				$items[] = $this->format_product_summary( $related );
			}
		}

		return array(
			'product_id' => $product_id,
			'items'      => $items,
			'currency'   => $this->context->get_currency(),
		);
	}

	/**
	 * Retrieve approved customer reviews for a product.
	 *
	 * @return array<string, mixed>
	 */
	public function get_product_reviews( int $product_id, int $page = 1, int $per_page = 10 ): array {
		$product  = $this->require_published_product( $product_id );
		$page     = max( 1, $page );
		$per_page = min( 50, max( 1, $per_page ) );

		$comments = $this->context->get_product_reviews(
			array(
				'post_id' => $product->get_id(),
				'status'  => 'approve',
				'type'    => 'review',
				'number'  => $per_page,
				'offset'  => ( $page - 1 ) * $per_page,
				'orderby' => 'comment_date_gmt',
				'order'   => 'DESC',
			)
		);

		$reviews = array();
		foreach ( $comments as $comment ) {
			if ( ! is_object( $comment ) ) {
				continue;
			}
			$comment_id = (int) $comment->comment_ID;
			$rating     = function_exists( 'get_comment_meta' ) ? (int) get_comment_meta( $comment_id, 'rating', true ) : 0;
			$verified   = function_exists( 'wc_review_is_from_verified_owner' )
				? (bool) wc_review_is_from_verified_owner( $comment_id )
				: false;

			$reviews[] = array(
				'id'         => $comment_id,
				'author'     => sanitize_text_field( (string) $comment->comment_author ),
				'rating'     => $rating,
				'verified'   => $verified,
				'content'    => wp_strip_all_tags( (string) $comment->comment_content ),
				'created_at' => (string) $comment->comment_date_gmt,
			);
		}

		return array(
			'product_id'     => $product->get_id(),
			'average_rating' => (float) $product->get_average_rating(),
			'review_count'   => (int) $product->get_review_count(),
			'page'           => $page,
			'per_page'       => $per_page,
			'reviews'        => $reviews,
		);
	}

	/**
	 * Load a product and ensure it exists and is published.
	 */
	private function require_published_product( int $product_id ): object {
		if ( $product_id <= 0 ) {
			throw new ServiceException( 'invalid_product_id', 'Product ID must be a positive integer.', 400 );
		}

		$product = $this->context->get_product( $product_id );
		if ( ! is_object( $product ) || 'publish' !== $product->get_status() ) {
			throw new ServiceException( 'product_not_found', 'Product not found.', 404 );
		}

		return $product;
	}

	/**
	 * Format a product object into a consistent summary array.
	 *
	 * @return array<string, mixed>
	 */
	private function format_product_summary( object $product ): array {
		return array(
			'id'            => (int) $product->get_id(),
			'name'          => (string) $product->get_name(),
			'slug'          => (string) $product->get_slug(),
			'sku'           => (string) $product->get_sku(),
			'type'          => (string) $product->get_type(),
			'price'         => $this->context->format_decimal( (string) $product->get_price() ),
			'regular_price' => $this->context->format_decimal( (string) $product->get_regular_price() ),
			'sale_price'    => '' !== (string) $product->get_sale_price()
				? $this->context->format_decimal( (string) $product->get_sale_price() )
				: null,
			'on_sale'       => (bool) $product->is_on_sale(),
			'in_stock'      => (bool) $product->is_in_stock(),
			'stock_status'  => (string) $product->get_stock_status(),
			'permalink'     => (string) $product->get_permalink(),
		);
	}
}
