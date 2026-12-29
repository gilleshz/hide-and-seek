@file:Suppress("MagicNumber") // Colour and reading tables.

package fr.gshz.hideandseek.feature.map

import fr.gshz.hideandseek.domain.model.Edition
import fr.gshz.hideandseek.domain.model.WeatherMetric
import kotlin.math.roundToInt

private const val KMH_PER_MPH = 1.609344

/** Reading to 0xRRGGBB stops, in the units players see, blended linearly in between. */
internal data class WeatherScale(val stops: List<Pair<Double, Int>>) {
    val min: Double get() = stops.first().first
    val max: Double get() = stops.last().first

    fun colorAt(value: Double): Int {
        val clamped = value.coerceIn(min, max)
        val upper = stops.indexOfFirst { it.first >= clamped }.coerceAtLeast(1)
        val (from, low) = stops[upper - 1]
        val (to, high) = stops[upper]
        val t = (clamped - from) / (to - from)
        return listOf(16, 8, 0).fold(0) { rgb, shift ->
            val a = low shr shift and 0xFF
            val b = high shr shift and 0xFF
            rgb or ((a + (b - a) * t).roundToInt() shl shift)
        }
    }
}

private val temperatureCelsius = listOf(
    -10.0 to 0x313695, 0.0 to 0x4575B4, 10.0 to 0x74ADD1, 18.0 to 0xFEE090,
    25.0 to 0xF46D43, 32.0 to 0xD73027, 40.0 to 0x7F0000,
)
private val humidity = listOf(
    0.0 to 0xD8B365, 30.0 to 0xF6E8C3, 50.0 to 0xC7EAE5, 70.0 to 0x5AB4AC, 100.0 to 0x01665E,
)
private val windKmh = listOf(
    0.0 to 0xF2F0F7, 10.0 to 0xCBC9E2, 20.0 to 0x9E9AC8, 35.0 to 0x756BB1, 60.0 to 0x3F007D,
)

// Each index's usual band colours, placed mid-band.
private val europeanAqi = listOf(
    0.0 to 0x50F0E6, 30.0 to 0x50CCAA, 50.0 to 0xF0E641, 70.0 to 0xFF5050,
    90.0 to 0x960032, 120.0 to 0x7D2181,
)
private val usAqi = listOf(
    0.0 to 0x00E400, 25.0 to 0x00E400, 75.0 to 0xFFFF00, 125.0 to 0xFF7E00,
    175.0 to 0xFF0000, 250.0 to 0x8F3F97, 350.0 to 0x7E0023,
)
private val rainChance = listOf(0.0 to 0xF7FBFF, 30.0 to 0xC6DBEF, 60.0 to 0x6BAED6, 100.0 to 0x08306B)

internal fun weatherScale(metric: WeatherMetric, edition: Edition): WeatherScale {
    val imperial = edition == Edition.Imperial
    val stops = when (metric) {
        WeatherMetric.Temperature ->
            temperatureCelsius.map { (c, rgb) -> (if (imperial) c * 9 / 5 + 32 else c) to rgb }
        WeatherMetric.Wind -> windKmh.map { (kmh, rgb) -> (if (imperial) kmh / KMH_PER_MPH else kmh) to rgb }
        WeatherMetric.Humidity -> humidity
        WeatherMetric.AirQuality -> if (imperial) usAqi else europeanAqi
        WeatherMetric.RainChance -> rainChance
    }
    return WeatherScale(stops)
}
