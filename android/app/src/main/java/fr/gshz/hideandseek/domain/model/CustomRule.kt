package fr.gshz.hideandseek.domain.model

enum class CustomRule(val wireValue: String) {
    CompactThermometer("compact_thermometer"),
    ExpertDistances("expert_distances"),
    ExpertCategories("expert_categories"),
    ExpertNoReward("expert_no_reward"),
    ExpertRepeat("expert_repeat"),
    ExpertPhotos("expert_photos"),
    RandomPhoto("random_photo"),
    WeatherQuestions("weather_questions"),
    ExpertMatching("expert_matching"),
    ;

    companion object {
        /** What the "Expert mode" checkbox ticks; the server has no such flag. */
        val expertMode: Set<CustomRule> = setOf(
            ExpertDistances, ExpertCategories, ExpertNoReward, ExpertRepeat, ExpertPhotos, RandomPhoto,
            WeatherQuestions, ExpertMatching,
        )

        /** An unknown value is a newer server's rule: this app cannot honour it, so it is dropped. */
        fun fromWireValues(values: List<String>?): Set<CustomRule> =
            values.orEmpty().mapNotNull { value -> entries.firstOrNull { it.wireValue == value } }.toSet()
    }
}
