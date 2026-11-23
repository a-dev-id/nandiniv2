<?php

namespace App\Support;

use App\Models\Page;

final class HomepageStructuredData
{
    /** @return array<string, mixed> */
    public static function make(Page $page): array
    {
        $url = rtrim((string) config('resort.url'), '/');
        $name = (string) config('resort.name');
        $logoUrl = (string) config('resort.logo_url');
        $email = (string) config('resort.email');
        $telephone = (string) config('resort.telephone');
        $sameAs = array_values(config('resort.same_as', []));
        $address = config('resort.address', []);

        $websiteId = $url.'/#website';
        $hotelId = $url.'/#hotel';
        $imageUrl = self::imageUrl((string) $page->hero_image, $url);
        $description = (string) $page->meta_description;

        return [
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'WebSite',
                    '@id' => $websiteId,
                    'url' => $url,
                    'name' => $name,
                    'publisher' => ['@id' => $hotelId],
                ],
                [
                    '@type' => 'ImageObject',
                    '@id' => $url.'/#primaryimage',
                    'url' => $imageUrl,
                    'contentUrl' => $imageUrl,
                ],
                [
                    '@type' => 'WebPage',
                    '@id' => $url.'/#webpage',
                    'url' => $url,
                    'name' => (string) ($page->meta_title ?: $page->title),
                    'isPartOf' => ['@id' => $websiteId],
                    'inLanguage' => app()->getLocale(),
                    'mainEntity' => ['@id' => $hotelId, '@type' => 'Hotel'],
                    'description' => $description,
                    'primaryImageOfPage' => ['@id' => $url.'/#primaryimage', '@type' => 'ImageObject'],
                ],
                [
                    '@type' => 'Hotel',
                    '@id' => $hotelId,
                    'name' => $name,
                    'url' => $url,
                    'description' => $description,
                    'image' => $imageUrl,
                    'logo' => $logoUrl,
                    'telephone' => $telephone,
                    'email' => $email,
                    'address' => [
                        '@type' => 'PostalAddress',
                        'streetAddress' => (string) ($address['street_address'] ?? ''),
                        'addressLocality' => (string) ($address['locality'] ?? ''),
                        'addressRegion' => (string) ($address['region'] ?? ''),
                        'postalCode' => (string) ($address['postal_code'] ?? ''),
                        'addressCountry' => (string) ($address['country'] ?? ''),
                    ],
                    'sameAs' => $sameAs,
                    'geo' => [
                        '@type' => 'GeoCoordinates',
                        'latitude' => -8.4153606,
                        'longitude' => 115.23777,
                    ],
                    'hasMap' => 'https://maps.google.com/?cid=17174362122172107264',
                    'makesOffer' => [
                        ['@type' => 'Offer', 'name' => 'Curated Escapes at Nandini Jungle'],
                        ['@type' => 'Offer', 'name' => 'Riverside Bliss: Half-Day Picnic and Wellness Escape at the River'],
                        ['@type' => 'Offer', 'name' => 'Black Friday Limited-Time Offer'],
                    ],
                    'contactPoint' => ['@id' => $url.'/#contact', '@type' => 'ContactPoint'],
                ],
                [
                    '@type' => 'HotelRoom',
                    '@id' => $url.'/#private-jungle-villas-and-royal-suites',
                    'name' => 'Private Jungle Villas & Royal Suites',
                    'containedInPlace' => ['@id' => $hotelId, '@type' => 'Hotel'],
                ],
                [
                    '@type' => 'HotelRoom',
                    '@id' => $url.'/#presidential-royal-suite',
                    'name' => 'Presidential Royal Suite',
                    'containedInPlace' => ['@id' => $hotelId, '@type' => 'Hotel'],
                ],
                [
                    '@type' => 'ContactPoint',
                    '@id' => $url.'/#contact',
                    'email' => $email,
                    'telephone' => $telephone,
                    'contactType' => 'reservations',
                    'availableLanguage' => ['en'],
                ],
                [
                    '@type' => 'FAQPage',
                    '@id' => $url.'/#faqpage',
                    'isPartOf' => ['@id' => $url.'/#webpage'],
                    'mainEntity' => self::homepageQuestions(),
                ],
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function homepageQuestions(): array
    {
        $questions = [
            ['Where is Nandini Jungle by Hanging Gardens located?', 'Nandini Jungle by Hanging Gardens is located in Banjar Susut, Desa Buahan, Payangan, Bali 80571, Indonesia, overlooking the Ayung River valley in the greater Ubud area.'],
            ['What types of accommodations are available at the resort?', 'The resort features private Jungle Villas (including Jungle View, Sunrise View, and Panoramic Jungle View Villas) as well as Royal Suites such as the Private Garden Royal Suite, Jungle View Royal Suite, Panoramic Corner Jacuzzi Royal Suite, and Presidential Royal Suite.'],
            ['What dining options are available at the resort?', 'Dining venues include Wild Ginger Restaurant, serving a blend of authentic local flavors and international cuisine, as well as the Bar & Lounge offering handcrafted cocktails, fine wines, and beverages.'],
            ['When and where is Afternoon Tea served?', 'Afternoon Tea is served at the Lounge and Bar exclusively for guests from 3:00 PM to 5:00 PM, featuring a selection of premium teas and delectable treats.'],
            ['What spa and wellness treatments are offered?', 'Essence Spa offers treatments inspired by Bali\'s rainforest, including a Spa Jacuzzi, signature Wine Spa treatments, and Spa by the River.'],
            ['What adventure activities are available nearby?', 'Guests can enjoy Ayung River white water rafting (approx. 15 minutes away), ATV adventures through jungles and rice fields (within 30 minutes), Mount Batur sunrise tours via trekking or Land Rover/VW safari (approx. 45 minutes away), and visits to The Mason Elephant Park.'],
        ];

        return array_map(static fn (array $question): array => [
            '@type' => 'Question',
            'name' => $question[0],
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => $question[1]],
        ], $questions);
    }

    private static function imageUrl(string $image, string $baseUrl): string
    {
        $image = trim($image);

        if (str_starts_with($image, 'https://') || str_starts_with($image, 'http://')) {
            return $image;
        }

        $path = ltrim($image, '/');

        if (! str_starts_with($path, 'storage/')) {
            $path = 'storage/'.$path;
        }

        return $baseUrl.'/'.ltrim($path, '/');
    }
}
