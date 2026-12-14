<?php

namespace Tests\Feature\Newsletter;

use App\Shared\Support\Spam\FormTimeTrap;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;

/**
 * Submits the public newsletter signup the way a real visitor's browser
 * does: with a time-trap token issued long enough ago to pass
 * (NewsletterController::subscribe()).
 */
trait SignsUpForNewsletter
{
    /**
     * @param  array<string, mixed>  $data
     */
    protected function signUp(array $data): TestResponse
    {
        return $this->from('/')->post(route('newsletter.subscribe'), [
            FormTimeTrap::FIELD => $this->agedTimeTrapToken(),
            ...$data,
        ]);
    }

    protected function agedTimeTrapToken(): string
    {
        $now = now();
        Carbon::setTestNow($now->copy()->subSeconds(30));
        $token = app(FormTimeTrap::class)->issue();
        Carbon::setTestNow($now);

        return $token;
    }
}
