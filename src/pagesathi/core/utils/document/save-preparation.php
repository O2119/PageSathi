<?php
namespace PageSathi\Core\Utils\Document;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Request-local prepared data, never stored in document JSON or accepted from a request. */
final class Save_Preparation {
	private $data;
	private $filtered;
	private $main_post_id;

	public function __construct( array $data, bool $filtered, int $main_post_id ) {
		$this->data = $data;
		$this->filtered = $filtered;
		$this->main_post_id = $main_post_id;
	}

	public function get_data(): array { return $this->data; }
	public function filters_applied(): bool { return $this->filtered; }
	public function get_main_post_id(): int { return $this->main_post_id; }
}
