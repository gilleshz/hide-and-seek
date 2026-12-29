package fr.gshz.hideandseek.feature.map

import fr.gshz.hideandseek.domain.model.Edition
import fr.gshz.hideandseek.domain.model.WeatherGrid
import fr.gshz.hideandseek.domain.model.WeatherMetric
import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Test

class WeatherOverlayTest {

    // One degree more per column, west to east.
    private val grid = WeatherGrid(48.0, 2.0, 48.9, 2.9, 10, List(100) { 50.0 + it % 10 })

    @Test
    fun readingMatchesTheServerInterpolation() {
        assertEquals(50, grid.valueAt(48.0, 2.0))
        assertEquals(59, grid.valueAt(48.9, 2.9))
        assertEquals(54, grid.valueAt(48.45, 2.42))
        assertEquals(59, grid.valueAt(50.0, 5.0))
        val negative = grid.copy(values = List(100) { -2.5 })
        assertEquals(-3, negative.valueAt(48.0, 2.0))
    }

    @Test
    fun coloursAreAbsoluteAndFollowTheUnits() {
        val metric = weatherScale(WeatherMetric.Temperature, Edition.Metric)
        val imperial = weatherScale(WeatherMetric.Temperature, Edition.Imperial)

        assertEquals(0x4575B4, metric.colorAt(0.0))
        assertEquals(0x4575B4, imperial.colorAt(32.0))
        assertEquals(0x7F0000, metric.colorAt(60.0))
        assertEquals(0x5D91C3, metric.colorAt(5.0))
    }

    @Test
    fun spreadReportsTheAreaAndTheSeekersReading() {
        assertEquals(WeatherSpread(50, 59, 54), grid.spread(ZonePin(48.45, 2.42)))
        assertTrue(weatherOverlayGeoJson(grid, WeatherMetric.Temperature).contains("\"color\":\"#7F0000\""))
    }
}
