package fr.gshz.hideandseek.domain.model

/** A catalog option the server says cannot be asked again yet (the expert_repeat rule). */
data class UsedOption(
    val category: QuestionCategory,
    val meters: Double? = null,
    val featureType: String? = null,
    val transitLine: Boolean = false,
    val stationNameLength: Boolean = false,
    val seaLevel: Boolean = false,
    val photoTarget: String? = null,
    val weatherMetric: String? = null,
    val coordinate: String? = null,
    val custom: Boolean = false,
)
