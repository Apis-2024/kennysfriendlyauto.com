<script setup>
import { computed } from 'vue';
import Icon from '@/Components/Icon.vue';

const props = defineProps({
    googleReviews: {
        type: Object,
        default: () => ({ status: 'fallback', rating: null, user_rating_count: null, google_maps_url: '', attribution: 'Reviews on Google', reviews: [] }),
    },
});

const isLive = computed(() => props.googleReviews?.status === 'live' && (props.googleReviews?.reviews?.length > 0 || props.googleReviews?.rating !== null));
const mapsUrl = computed(() => props.googleReviews?.google_maps_url || '');
</script>

<template>
    <section v-if="isLive" class="site-section reviews-section" aria-labelledby="customer-reviews-heading">
        <div class="site-container">
            <template>
                <div class="reviews-header">
                    <div>
                        <p class="dealer-kicker">Verified Google Business Profile</p>
                        <h2 id="customer-reviews-heading">What Our Customers Say</h2>
                    </div>
                    <div class="reviews-summary-box">
                        <div v-if="googleReviews.rating !== null" class="reviews-rating-row">
                            <strong>{{ Number(googleReviews.rating).toFixed(1) }}</strong>
                            <span class="reviews-stars" :aria-label="`${googleReviews.rating} out of 5 stars`">
                                <span v-for="star in 5" :key="star" :class="{ 'is-filled': star <= Math.round(googleReviews.rating) }">★</span>
                            </span>
                        </div>
                        <p v-if="googleReviews.user_rating_count !== null" class="reviews-count">
                            Based on {{ googleReviews.user_rating_count }} Google reviews
                        </p>
                        <span class="reviews-attribution">{{ googleReviews.attribution || 'Reviews powered by Google' }}</span>
                    </div>
                </div>

                <div v-if="googleReviews.reviews?.length" class="reviews-grid">
                    <article v-for="(review, idx) in googleReviews.reviews" :key="`${review.author_name}-${idx}`" class="review-card">
                        <div class="review-card-top">
                            <div class="review-author-block">
                                <img
                                    v-if="review.author_avatar_url"
                                    :src="review.author_avatar_url"
                                    :alt="`${review.author_name} Google Maps profile photo`"
                                    width="40"
                                    height="40"
                                    loading="lazy"
                                    referrerpolicy="no-referrer"
                                >
                                <div>
                                    <h3 class="review-author">
                                        <a v-if="review.author_url" :href="review.author_url" target="_blank" rel="noopener noreferrer">{{ review.author_name }}</a>
                                        <span v-else>{{ review.author_name }}</span>
                                    </h3>
                                    <p v-if="review.relative_time" class="review-date">{{ review.relative_time }}</p>
                                </div>
                            </div>
                            <span class="reviews-stars" :aria-label="`${review.rating} out of 5 stars`">
                                <span v-for="star in 5" :key="star" :class="{ 'is-filled': star <= review.rating }">★</span>
                            </span>
                        </div>
                        <p class="review-text">{{ review.text }}</p>
                        <a :href="review.source_url" target="_blank" rel="noopener noreferrer" class="review-source-link">
                            View on Google <Icon name="external-link" />
                        </a>
                    </article>
                </div>

                <p class="reviews-order-note">Reviews are shown in Google Maps relevance order. No rating filter is applied.</p>

                <div class="reviews-footer">
                    <a :href="mapsUrl" target="_blank" rel="noopener noreferrer" class="btn-secondary">
                        Read More Reviews on Google <Icon name="external-link" />
                    </a>
                </div>
            </template>
        </div>
    </section>
</template>
