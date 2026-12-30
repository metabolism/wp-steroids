<?php

declare(strict_types=1);

namespace WPS\Plugins\Timber;

if (class_exists(\Timber\Post::class)) {
    class Post extends \Timber\Post
    {
        /**
         * @param array<string, mixed> $options
         */
        public function excerpt(array $options = []): string
        {
            if ($this->post_excerpt || !has_blocks((string) $this->post_content)) {
                return (string) parent::excerpt(array_merge($options, ['read_more' => false]));
            }

            return '';
        }

        public function template(): string
        {
            return (string) (get_page_template_slug($this->id) ?: '');
        }

        public function hasExcerpt(): bool
        {
            return !empty($this->post_excerpt);
        }

        /**
         * @return mixed
         */
        public function customField(string $fieldName)
        {
            return $this->meta($fieldName);
        }

        /**
         * @param mixed $queryArgs
         * @param array<string, mixed> $options
         * @return mixed
         */
        public function term($queryArgs = [], $options = [])
        {
            if (!is_array($queryArgs) || isset($queryArgs[0])) {
                $queryArgs = ['taxonomy' => $queryArgs];
            }

            $queryArgs['number'] = 1;
            $terms = $this->terms($queryArgs, $options);

            return $terms[0] ?? null;
        }
    }
}
