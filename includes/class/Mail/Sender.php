<?php

declare(strict_types=1);

namespace WPS\Mail;

class Sender
{
    public function __construct()
    {
        add_action('admin_init', [$this, 'emailSenderRegister']);
        add_filter('wp_mail_from', [$this, 'senderFromEmail'], 9);
        add_filter('wp_mail_from_name', [$this, 'senderFromName'], 9);
    }

    public function emailSenderRegister(): void
    {
        add_settings_section('wps_email_sender_settings_section', __('Emails', 'wp-steroids'), static function () {

            printf('<p>%s</p>', esc_html__('WordPress Default Mail Sender Name and Email Address', 'wp-steroids'));

        }, 'general');

        add_settings_field('wps_email_sender_name', __('Sender Name', 'wp-steroids'), static function () {

            $value = (string) get_option('wps_email_sender_name', '');
            printf(
                '<input name="wps_email_sender_name" type="text" class="regular-text" value="%s" placeholder="%s"/>',
                esc_attr($value),
                esc_attr__('Wordpress', 'wp-steroids')
            );

        }, 'general', 'wps_email_sender_settings_section');

        register_setting('general', 'wps_email_sender_name', ['sanitize_callback' => 'sanitize_text_field']);

        add_settings_field('wps_sender_email_address', __('Sender Email', 'wp-steroids'), static function () {

            $siteHost = (string) wp_parse_url(network_home_url(), PHP_URL_HOST);
            $defaultEmail = 'wordpress@' . $siteHost;
            $value = (string) get_option('wps_sender_email_address', '');

            printf(
                '<input name="wps_sender_email_address" type="email" class="regular-text" value="%s" placeholder="%s"/>',
                esc_attr($value),
                esc_attr($defaultEmail)
            );

        }, 'general', 'wps_email_sender_settings_section');

        register_setting('general', 'wps_sender_email_address', ['sanitize_callback' => 'sanitize_email']);
    }

    /**
     * @param mixed $emailAddress
     * @return mixed
     */
    public function senderFromEmail($emailAddress)
    {
        $configured = get_option('wps_sender_email_address');

        return (is_string($configured) && $configured !== '') ? $configured : $emailAddress;
    }

    /**
     * @param mixed $name
     * @return mixed
     */
    public function senderFromName($name)
    {
        $configured = get_option('wps_email_sender_name');

        return (is_string($configured) && $configured !== '') ? $configured : $name;
    }
}
