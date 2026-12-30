<?php

declare(strict_types=1);

namespace WPS\Content;

class Guid
{
    private const URL_NAMESPACE_UUID = '6ba7b811-9dad-11d1-80b4-00c04fd430c8';

    public function __construct()
    {
        add_action('save_post', [$this, 'update']);
        add_action('add_attachment', [$this, 'update']);
    }

    /**
     * @param mixed $postId
     */
    public function update($postId): void
    {
        $postId = (int) $postId;
        if ($postId <= 0) {
            return;
        }

        $guid = (string) get_the_guid($postId);
        if (str_starts_with($guid, 'urn:uuid:')) {
            return;
        }

        global $wpdb;
        $wpdb->update(
            $wpdb->posts,
            ['guid' => 'urn:uuid:' . $this->uuid(WP_HOME . '?p=' . $postId)],
            ['ID' => $postId],
            ['%s'],
            ['%d']
        );
    }

    private function uuid(string $name, string $nsUuid = self::URL_NAMESPACE_UUID): string
    {
        $hash = sha1($nsUuid . $name);
        $octets = str_split(substr($hash, 0, 16));

        // Set UUID version 5 (0101 in high nibble of octet 6).
        $octets[6] = chr((ord($octets[6]) & 0x0f) | 0x50);
        // Set RFC 4122 variant (10xx in high bits of octet 8).
        $octets[8] = chr((ord($octets[8]) & 0x3f) | 0x80);

        $hex = implode('', array_map('bin2hex', $octets));

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split($hex, 4));
    }
}
