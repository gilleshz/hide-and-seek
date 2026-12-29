package fr.gshz.hideandseek.feature.map

import fr.gshz.hideandseek.domain.model.Edition
import fr.gshz.hideandseek.domain.model.WeatherGrid
import fr.gshz.hideandseek.domain.model.WeatherMetric
import java.util.Locale

/** Cells drawn per grid cell and axis. */
private const val OVERLAY_SUBDIVISIONS = 6
private const val CELL_CENTRE = 0.5

/** What the readings across the grid span, and the seeker's own. */
data class WeatherSpread(val min: Int, val max: Int, val own: Int?)

internal fun WeatherGrid.spread(seeker: ZonePin?): WeatherSpread {
    val readings = cellReadings().map { it.third }
    return WeatherSpread(readings.min(), readings.max(), seeker?.let { valueAt(it.latitude, it.longitude) })
}

/** Squares coloured on the metric's fixed scale, so a colour always means the same reading. */
internal fun weatherOverlayGeoJson(grid: WeatherGrid, metric: WeatherMetric): String {
    val latStep = (grid.north - grid.south) / grid.steps()
    val lngStep = (grid.east - grid.west) / grid.steps()
    val scale = weatherScale(metric, grid.edition)
    val features = grid.cellReadings().joinToString(",") { (row, col, value) ->
        val s = grid.south + row * latStep
        val w = grid.west + col * lngStep
        val n = s + latStep
        val e = w + lngStep
        val color = "#%06X".format(Locale.ROOT, scale.colorAt(value.toDouble()))
        """{"type":"Feature","properties":{"color":"$color"},""" +
            """"geometry":{"type":"Polygon","coordinates":[[[$w,$s],[$e,$s],[$e,$n],[$w,$n],[$w,$s]]]}}"""
    }
    return """{"type":"FeatureCollection","features":[$features]}"""
}

private fun WeatherGrid.steps(): Int = (size - 1) * OVERLAY_SUBDIVISIONS

private fun WeatherGrid.cellReadings(): List<Triple<Int, Int, Int>> = (0 until steps()).flatMap { row ->
    (0 until steps()).map { col ->
        val latitude = south + (north - south) * (row + CELL_CENTRE) / steps()
        val longitude = west + (east - west) * (col + CELL_CENTRE) / steps()
        Triple(row, col, valueAt(latitude, longitude))
    }
}

internal fun formatWeather(value: Int, metric: WeatherMetric, edition: Edition): String {
    val imperial = edition == Edition.Imperial
    return when (metric) {
        WeatherMetric.Temperature -> "$value ${if (imperial) "°F" else "°C"}"
        WeatherMetric.Humidity, WeatherMetric.RainChance -> "$value%"
        WeatherMetric.Wind -> "$value ${if (imperial) "mph" else "km/h"}"
        WeatherMetric.AirQuality -> value.toString()
    }
}
