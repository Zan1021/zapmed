<?php

namespace Tests\Feature;

use App\Livewire\Patient\BookingJourney;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * "Find your care" welcome step that opens the weight-loss journey (Craig's onboarding, 4 Dec 2026).
 */
class CareIntroStepTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('onboarding.enabled_slugs', ['weight-loss', 'acne-treatment']);
    }

    public function test_weight_loss_opens_on_the_welcome_step_with_real_prices(): void
    {
        Livewire::test(BookingJourney::class, ['slug' => 'weight-loss'])
            ->assertSet('stage', 'care')
            ->assertSee('Book your online doctor appointment')
            ->assertSee('R700')
            ->assertSee('R450')
            ->assertSee('Medication is charged separately');
    }

    public function test_medicine_prices_are_hidden_unless_switched_on(): void
    {
        config()->set('onboarding.show_medicine_prices', false);
        Livewire::test(BookingJourney::class, ['slug' => 'weight-loss'])
            ->assertDontSee('Wegovy')
            ->assertDontSee('Mounjaro');

        config()->set('onboarding.show_medicine_prices', true);
        Livewire::test(BookingJourney::class, ['slug' => 'weight-loss'])
            ->assertSee('Wegovy')
            ->assertSee('Mounjaro');
    }

    public function test_start_now_moves_to_the_questions_and_back_returns(): void
    {
        Livewire::test(BookingJourney::class, ['slug' => 'weight-loss'])
            ->call('startAssessment')
            ->assertSet('stage', 'assessment')
            ->assertSet('cursor', 0)
            ->call('backToCare')
            ->assertSet('stage', 'care');
    }

    public function test_other_treatments_still_start_on_question_one(): void
    {
        Livewire::test(BookingJourney::class, ['slug' => 'acne-treatment'])
            ->assertSet('stage', 'assessment')
            ->call('backToCare')
            ->assertSet('stage', 'assessment');
    }

    public function test_plan_toggle_shows_both_plans_and_the_chosen_price(): void
    {
        Livewire::test(BookingJourney::class, ['slug' => 'weight-loss'])
            ->assertSee('Subscription')->assertSee('Once-off')
            ->assertSet('feeCents', 70000)
            ->call('selectPlan', 'once_off')
            ->assertSet('feeCents', 80000)
            ->assertSee('R800')->assertSee('Delivery')
            ->call('selectPlan', 'nonsense')
            ->assertSet('plan', 'once_off')->assertSet('feeCents', 80000);
    }

    public function test_plan_choice_can_be_switched_off(): void
    {
        config()->set('onboarding.plans', []);

        Livewire::test(BookingJourney::class, ['slug' => 'weight-loss'])
            ->assertDontSee('Once-off')
            ->assertSet('feeCents', 70000);
    }
}