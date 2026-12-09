<?php
/**
 * In-memory fake — the second adapter at the environment seam (T9).
 *
 * Configure request state + content via public properties; counters record
 * how the Detector exercised the seam (memoization assertions).
 */
class BWS_GP_Fake_Environment implements BWS_GP_Environment {

	/** @var bool */
	public $singular = false;

	/** @var int */
	public $queried_id = 0;

	/** @var array post_id => [ meta_key => value ] */
	public $meta = array();

	/** @var array "hook|callback" strings that are attached */
	public $hooks = array();

	/** @var int[] IDs of the Layout Elements GP passed for this request */
	public $layout_elements = array();

	/** @var string */
	public $sidebar = 'no-sidebar';

	/** @var bool GP Premium's Disable Elements module loaded (V35). On by default, as on every site seen so far. */
	public $de_module_active = true;

	/** @var array method => call count */
	public $calls = array();

	private function tally( $method ) {
		$this->calls[ $method ] = isset( $this->calls[ $method ] ) ? $this->calls[ $method ] + 1 : 1;
	}

	public function is_singular() {
		$this->tally( 'is_singular' );
		return $this->singular;
	}

	public function queried_object_id() {
		$this->tally( 'queried_object_id' );
		return $this->queried_id;
	}

	public function post_meta( $post_id, $key ) {
		$this->tally( 'post_meta' );
		return isset( $this->meta[ $post_id ][ $key ] ) ? $this->meta[ $post_id ][ $key ] : '';
	}

	public function has_hook( $hook, $callback ) {
		$this->tally( 'has_hook' );
		return in_array( $hook . '|' . $callback, $this->hooks, true );
	}

	public function layout_element_ids() {
		$this->tally( 'layout_element_ids' );
		return $this->layout_elements;
	}

	public function disable_elements_module_active() {
		$this->tally( 'disable_elements_module_active' );
		return $this->de_module_active;
	}

	public function sidebar_layout() {
		$this->tally( 'sidebar_layout' );
		return $this->sidebar;
	}
}
