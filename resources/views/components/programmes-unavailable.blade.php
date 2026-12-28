@props([
    'title' => 'No programmes here',
    'accent' => 'just yet',
    'description' => 'We don’t have a programme in this category right now. Do check back later, or explore our free tools meanwhile.',
])

<x-category-tab-empty
    variant="programmes"
    :title="$title"
    :accent="$accent"
    :description="$description"
    :action-href="route('tools.index')"
    action-label="Explore Free Tools"
/>