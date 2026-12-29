package fr.gshz.hideandseek.data.remote.dto

import kotlinx.serialization.Serializable

@Serializable
data class WeatherPreviewDto(
    val south: Double,
    val west: Double,
    val north: Double,
    val east: Double,
    val size: Int,
    val values: List<Double>,
    val edition: String,
)
