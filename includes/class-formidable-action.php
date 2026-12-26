<?php
/**
 * Formidable action: add the entry to a list.
 *
 * Loaded only after Formidable has declared FrmFormAction.
 *
 * @package DKNM\NewsletterForSendGrid
 */

namespace DKNM\NewsletterForSendGrid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Formidable_Action extends \FrmFormAction {

	public function __construct() {
		$action_ops = array(
			'classes'     => 'dashicons dashicons-email-alt',
			'limit'       => 99,
			'active'      => true,
			'priority'    => 25,
			'event'       => array( 'create' ),
			'group'       => 'marketing',
			'keywords'    => 'subscribe, list, newsletter, email',
			'color'       => '#1d4e89',
			'description' => __( 'Add the person to a list', 'dk-newsletter-for-sendgrid' ),
		);
		parent::__construct( 'dknm_nlsg_subscribe', __( 'Subscribe', 'dk-newsletter-for-sendgrid' ), $action_ops );
		add_action( 'frm_trigger_dknm_nlsg_subscribe_action', array( $this, 'trigger' ), 10, 4 );
	}

	public function get_defaults() {
		return array(
			'list_id'    => 0,
			'email'      => '',
			'first_name' => '',
			'last_name'  => '',
		);
	}

	/**
	 * @param object $form_action Saved action.
	 * @param array  $args        Includes the form object.
	 */
	public function form( $form_action, $args = array() ) {
		$list_id = isset( $form_action->post_content['list_id'] ) ? (int) $form_action->post_content['list_id'] : 0;
		$email   = isset( $form_action->post_content['email'] ) ? (string) $form_action->post_content['email'] : '';
		$first   = isset( $form_action->post_content['first_name'] ) ? (string) $form_action->post_content['first_name'] : '';
		$last    = isset( $form_action->post_content['last_name'] ) ? (string) $form_action->post_content['last_name'] : '';
		$form_id = 0;
		if ( isset( $args['form'] ) && is_object( $args['form'] ) ) {
			$form_id = (int) $args['form']->id;
		}
		$fields = array();
		if ( $form_id && class_exists( 'FrmField' ) ) {
			$fields = \FrmField::get_all_for_form( $form_id );
		}
		echo '<div class="frm_grid_container">';
		echo '<p class="frm6 frm_form_field"><label for="' . esc_attr( $this->get_field_id( 'list_id' ) ) . '">' . esc_html__( 'List', 'dk-newsletter-for-sendgrid' ) . '</label>';
		echo '<select name="' . esc_attr( $this->get_field_name( 'list_id' ) ) . '" id="' . esc_attr( $this->get_field_id( 'list_id' ) ) . '">';
		echo '<option value="0">' . esc_html__( 'Select a list', 'dk-newsletter-for-sendgrid' ) . '</option>';
		foreach ( Lists::all() as $list ) {
			echo '<option value="' . esc_attr( (string) $list['id'] ) . '" ' . selected( $list_id, (int) $list['id'], false ) . '>' . esc_html( $list['name'] ) . '</option>';
		}
		echo '</select></p>';
		$this->field_select( __( 'Email field', 'dk-newsletter-for-sendgrid' ), 'email', $email, $fields );
		$this->field_select( __( 'First name field', 'dk-newsletter-for-sendgrid' ), 'first_name', $first, $fields, 'first' );
		$this->field_select( __( 'Last name field', 'dk-newsletter-for-sendgrid' ), 'last_name', $last, $fields, 'last' );
		echo '</div>';
		echo '<p class="description">' . esc_html__( 'On submit, the selected email is added to that list. No message is sent from this action. Double opt-in still applies. A name field with separate first and last inputs can be chosen for both name settings. A single text field fills only the setting where it is selected.', 'dk-newsletter-for-sendgrid' ) . '</p>';
	}

	/**
	 * @param object $action Saved action.
	 * @param object $entry  Form entry.
	 */
	public function trigger( $action, $entry, $form = null, $event = '' ) {
		unset( $form, $event );
		$content = is_object( $action ) && isset( $action->post_content ) ? $action->post_content : array();
		if ( is_string( $content ) ) {
			$content = maybe_unserialize( $content );
		}
		if ( is_object( $content ) ) {
			$content = (array) $content;
		}
		if ( ! is_array( $content ) ) {
			return;
		}
		$list_id = (int) ( $content['list_id'] ?? 0 );
		if ( $list_id <= 0 || ! Lists::get( $list_id ) ) {
			return;
		}
		$email = $this->entry_value( $entry, $content['email'] ?? 0 );
		if ( ! is_email( $email ) ) {
			return;
		}
		Subscribers::subscribe(
			array(
				'email'              => $email,
				'first_name'         => $this->entry_value( $entry, $content['first_name'] ?? 0, 'first' ),
				'last_name'          => $this->entry_value( $entry, $content['last_name'] ?? 0, 'last' ),
				'list_id'            => $list_id,
				'consent'            => 1,
				'allow_resubscribe'  => false,
			)
		);
	}

	/**
	 * @param array<int,object> $fields    Form fields.
	 * @param string            $name_part For a Formidable name field, which input this setting reads.
	 */
	private function field_select( $label, $key, $current, array $fields, $name_part = '' ) {
		echo '<p class="frm6 frm_form_field"><label for="' . esc_attr( $this->get_field_id( $key ) ) . '">' . esc_html( $label ) . '</label>';
		echo '<select name="' . esc_attr( $this->get_field_name( $key ) ) . '" id="' . esc_attr( $this->get_field_id( $key ) ) . '">';
		echo '<option value="">' . esc_html__( 'None', 'dk-newsletter-for-sendgrid' ) . '</option>';
		foreach ( $fields as $field ) {
			if ( empty( $field->id ) || in_array( $field->type, array( 'divider', 'end_divider', 'html', 'break', 'form', 'submit' ), true ) ) {
				continue;
			}
			$name = isset( $field->name ) ? $field->name : ( '#' . $field->id );
			if ( 'name' === $field->type && 'first' === $name_part ) {
				$name .= ' (' . __( 'first', 'dk-newsletter-for-sendgrid' ) . ')';
			} elseif ( 'name' === $field->type && 'last' === $name_part ) {
				$name .= ' (' . __( 'last', 'dk-newsletter-for-sendgrid' ) . ')';
			}
			echo '<option value="' . esc_attr( (string) $field->id ) . '" ' . selected( (string) $current, (string) $field->id, false ) . '>' . esc_html( $name ) . '</option>';
		}
		echo '</select></p>';
	}

	/**
	 * Read one field. A name field is an array of first, middle, and last.
	 * A plain text field is returned whole for whichever setting selected it.
	 *
	 * @param string $part first, last, or empty.
	 */
	private function entry_value( $entry, $field_id, $part = '' ) {
		$field_id = (int) $field_id;
		if ( $field_id <= 0 || ! is_object( $entry ) ) {
			return '';
		}
		$value = null;
		if ( isset( $entry->metas[ $field_id ] ) ) {
			$value = $entry->metas[ $field_id ];
		} elseif ( class_exists( 'FrmEntryMeta' ) && ! empty( $entry->id ) ) {
			$value = \FrmEntryMeta::get_entry_meta_by_field( $entry->id, $field_id );
		}
		if ( is_string( $value ) ) {
			$decoded = maybe_unserialize( $value );
			if ( is_array( $decoded ) ) {
				$value = $decoded;
			}
		}
		if ( is_array( $value ) ) {
			if ( '' !== $part && isset( $value[ $part ] ) && is_scalar( $value[ $part ] ) ) {
				return trim( (string) $value[ $part ] );
			}
			if ( '' === $part ) {
				$pieces = array();
				foreach ( $value as $piece ) {
					if ( is_scalar( $piece ) && '' !== trim( (string) $piece ) ) {
						$pieces[] = trim( (string) $piece );
					}
				}
				return implode( ' ', $pieces );
			}
			return '';
		}
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}
}
