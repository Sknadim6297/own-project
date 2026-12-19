<?php

namespace App\Services\Professional;

use App\Models\Professional;
use App\Models\Review;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ProfessionalReviewManager
{
    /**
     * @return array<string, mixed>
     */
    public function listPayload(Request $request, Professional $professional): array
    {
        $query = Review::with('user')->where('professional_id', $professional->id);

        if ($request->filled('rating')) {
            $query->where('rating', $request->rating);
        }
        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->end_date);
        }

        $reviews = $query->orderBy('created_at', 'desc')->paginate(10)->appends($request->query());
        $summary = $this->panelSummary($professional);
        $public = $this->publicSummary($professional);

        return [
            'reviews' => $reviews->getCollection()->map(fn (Review $review) => $this->present($review))->values(),
            'summary' => $summary,
            'public_summary' => $public,
            'has_any_reviews' => $summary['total_reviews'] > 0,
            'filters' => [
                'rating' => $request->filled('rating') ? (int) $request->rating : null,
                'start_date' => $request->input('start_date'),
                'end_date' => $request->input('end_date'),
            ],
            'supports_search' => false,
            'supports_sorting' => false,
            'meta' => [
                'current_page' => $reviews->currentPage(),
                'last_page' => $reviews->lastPage(),
                'per_page' => $reviews->perPage(),
                'total' => $reviews->total(),
            ],
        ];
    }

    public function findOwned(Professional $professional, int $reviewId): Review
    {
        $review = Review::with('user')
            ->where('professional_id', $professional->id)
            ->find($reviewId);

        if (! $review) {
            throw new ProfessionalModuleException('Review not found.', 404);
        }

        return $review;
    }

    /**
     * Same figures as professional.reviews.index.
     *
     * @return array<string, mixed>
     */
    public function panelSummary(Professional $professional): array
    {
        $averageRating = Review::where('professional_id', $professional->id)->avg('rating') ?? 0;
        $totalReviews = Review::where('professional_id', $professional->id)->count();
        $ratingCounts = [];
        for ($i = 5; $i >= 1; $i--) {
            $ratingCounts[$i] = Review::where('professional_id', $professional->id)
                ->where('rating', $i)
                ->count();
        }

        $distribution = [];
        for ($i = 5; $i >= 1; $i--) {
            $count = $ratingCounts[$i];
            $distribution[] = [
                'rating' => $i,
                'count' => $count,
                'percentage' => $totalReviews > 0 ? ($count / $totalReviews) * 100 : 0,
            ];
        }

        return [
            'average_rating' => (float) $averageRating,
            'average_rating_label' => number_format((float) $averageRating, 1),
            'total_reviews' => $totalReviews,
            'rating_counts' => $ratingCounts,
            'distribution' => $distribution,
            'scope' => 'all_owned_reviews',
        ];
    }

    /**
     * Same approved-only figures as the customer expert profile.
     *
     * @return array<string, mixed>
     */
    public function publicSummary(Professional $professional): array
    {
        $approved = Review::query()
            ->where('professional_id', $professional->id)
            ->where('is_approved', 1);
        $count = (clone $approved)->count();
        $average = $count > 0 ? round((float) (clone $approved)->avg('rating'), 1) : null;

        return [
            'average_rating' => $average,
            'review_count' => $count,
            'scope' => 'approved_reviews',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function present(Review $review): array
    {
        $name = $review->user->name ?? 'Anonymous';

        return [
            'id' => $review->id,
            'rating' => (int) $review->rating,
            'review_text' => $review->review_text,
            'is_approved' => (bool) $review->is_approved,
            'visibility_label' => $review->is_approved ? 'Published' : 'Hidden from customer profile',
            'created_at' => $review->created_at?->toIso8601String(),
            'created_label' => $review->created_at?->format('M d, Y'),
            'customer' => [
                'id' => $review->user?->id,
                'name' => $name,
                'initial' => Str::upper(Str::substr($name, 0, 1)),
                'profile_image_url' => null,
            ],
            'booking' => null,
            'service' => null,
            'actions' => [
                'can_reply' => false,
                'can_report' => false,
                'can_edit' => false,
                'can_delete' => false,
                'can_moderate' => false,
            ],
        ];
    }
}
