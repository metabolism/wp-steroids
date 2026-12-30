<?php

declare(strict_types=1);

namespace WPS\Plugins\Timber;

if (class_exists(\Timber\MenuItem::class)) {
    class MenuItem extends \Timber\MenuItem
    {
        /**
         * @return mixed
         */
        public function aria_label()
        {
            return $this->meta('_menu_item_aria_label');
        }

        /**
         * @return mixed
         */
        public function anchor()
        {
            return $this->meta('_menu_item_anchor');
        }

        public function link(): string
        {
            $anchor = (string) ($this->anchor() ?: '');
            $link = (string) parent::link();

            if ($anchor !== '') {
                $link .= '#' . ltrim($anchor, '#');
            }

            return $link;
        }
    }
}
