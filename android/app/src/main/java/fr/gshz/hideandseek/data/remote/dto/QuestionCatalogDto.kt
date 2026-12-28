package fr.gshz.hideandseek.data.remote.dto

import kotlinx.serialization.Serializable

@Serializable
data class QuestionCatalogDto(
    val key: String,
    val options: List<QuestionCatalogOptionDto> = emptyList(),
)

@Serializable
data class QuestionCatalogOptionDto(
    val featureType: String? = null,
    val meters: Double? = null,
    val transitLine: Boolean = false,
    val stationNameLength: Boolean = false,
    val seaLevel: Boolean = false,
    val photoTarget: String? = null,
    val weatherMetric: String? = null,
    val coordinate: String? = null,
    val custom: Boolean = false,
    val used: Boolean = false,
)
