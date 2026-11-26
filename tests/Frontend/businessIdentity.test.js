import test from 'node:test';
import assert from 'node:assert/strict';
import { dealerSchema } from '../../resources/js/Services/dealerSchema.js';

test('homepage and vehicle seller schema share complete approved NAP without unverified coordinates', () => {
    const site = {
        name: 'Selective Wheels', domain: 'selectivewheelspa.com',
        address: '318 Spruce St, Windber, PA 15963, USA', city: 'Windber', state: 'PA', zip: '15963', country: 'USA',
        phone: '+1 814-247-0858', email: 'sales@selectivewheelspa.com',
        maps_url: 'https://www.google.com/maps/place/?q=place_id:ChIJs3rIth0Fy4kRSU8lUr3jMfM',
    };
    assert.deepEqual(dealerSchema(site), {
        '@type': 'AutoDealer', name: site.name, url: 'https://selectivewheelspa.com',
        telephone: site.phone, email: site.email, hasMap: site.maps_url,
        openingHoursSpecification: undefined,
        address: { '@type': 'PostalAddress', streetAddress: '318 Spruce St', addressLocality: 'Windber', addressRegion: 'PA', postalCode: '15963', addressCountry: 'US' },
    });
    assert.equal('geo' in dealerSchema(site), false);
    const changed = dealerSchema({ ...site, name: 'Configured dealer', city: 'Configured city', country: 'CA' });
    assert.equal(changed.name, 'Configured dealer');
    assert.equal(changed.address.addressLocality, 'Configured city');
    assert.equal(changed.address.addressCountry, 'CA');
});
