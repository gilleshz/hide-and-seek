package fr.gshz.hideandseek.core.ui

import fr.gshz.hideandseek.R
import fr.gshz.hideandseek.domain.model.CustomRule
import fr.gshz.hideandseek.domain.model.Edition

internal fun CustomRule.titleRes(): Int = when (this) {
    CustomRule.CompactThermometer -> R.string.custom_rule_smaller_thermometer
    CustomRule.ExpertDistances -> R.string.custom_rule_expert_distances
    CustomRule.ExpertCategories -> R.string.custom_rule_expert_categories
    CustomRule.ExpertNoReward -> R.string.custom_rule_expert_no_reward
    CustomRule.ExpertRepeat -> R.string.custom_rule_expert_repeat
    CustomRule.ExpertPhotos -> R.string.custom_rule_expert_photos
    CustomRule.RandomPhoto -> R.string.custom_rule_random_photo
    CustomRule.WeatherQuestions -> R.string.custom_rule_weather
    CustomRule.ExpertMatching -> R.string.custom_rule_expert_matching
}

internal fun CustomRule.hintRes(edition: Edition?): Int = when (this) {
    CustomRule.CompactThermometer -> if (edition == Edition.Imperial) {
        R.string.custom_rule_smaller_thermometer_hint_imperial
    } else {
        R.string.custom_rule_smaller_thermometer_hint_metric
    }
    CustomRule.ExpertDistances -> R.string.custom_rule_expert_distances_hint
    CustomRule.ExpertCategories -> R.string.custom_rule_expert_categories_hint
    CustomRule.ExpertNoReward -> R.string.custom_rule_expert_no_reward_hint
    CustomRule.ExpertRepeat -> R.string.custom_rule_expert_repeat_hint
    CustomRule.ExpertPhotos -> R.string.custom_rule_expert_photos_hint
    CustomRule.RandomPhoto -> R.string.custom_rule_random_photo_hint
    CustomRule.WeatherQuestions -> R.string.custom_rule_weather_hint
    CustomRule.ExpertMatching -> R.string.custom_rule_expert_matching_hint
}
