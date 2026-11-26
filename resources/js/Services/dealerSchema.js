export function dealerSchema(site) {
    return {
        '@type': 'AutoDealer',
        name: site.name,
        url: `https://${site.domain}`,
        telephone: site.phone,
        email: site.email,
        hasMap: site.maps_url,
        openingHoursSpecification: site.opening_hours,
        address: {
            '@type': 'PostalAddress',
            streetAddress: site.address?.split(',')[0],
            addressLocality: site.city,
            addressRegion: site.state,
            postalCode: site.zip,
            addressCountry: site.country === 'USA' ? 'US' : site.country,
        },
    };
}
