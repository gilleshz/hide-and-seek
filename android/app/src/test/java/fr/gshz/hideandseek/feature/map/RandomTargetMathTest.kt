package fr.gshz.hideandseek.feature.map

import fr.gshz.hideandseek.domain.model.Compass
import fr.gshz.hideandseek.domain.model.CustomRule
import fr.gshz.hideandseek.domain.model.GameSize
import fr.gshz.hideandseek.domain.model.PhotoTarget
import org.junit.jupiter.api.Assertions.assertEquals
import org.junit.jupiter.api.Test

class RandomTargetMathTest {

    @Test
    fun `destination point is the asked distance and bearing away`() {
        Compass.entries.forEach { direction ->
            val pin = destinationPoint(48.8566, 2.3522, 400.0, direction.degrees)

            assertEquals(400.0, haversineMeters(48.8566, 2.3522, pin.latitude, pin.longitude), 1.0)
            val bearing = bearingDegrees(48.8566, 2.3522, pin.latitude, pin.longitude)
            assertEquals(direction, Compass.nearest(bearing))
        }
    }

    @Test
    fun `nearest sector wraps around north`() {
        assertEquals(Compass.N, Compass.nearest(350.0))
        assertEquals(Compass.NW, Compass.nearest(-45.0))
        assertEquals(Compass.NE, Compass.nearest(23.0))
    }

    @Test
    fun `heading of a flat phone is where its top edge points`() {
        // Flat, top edge east: device x points south, y east, z up.
        val rotation = floatArrayOf(0f, 1f, 0f, -1f, 0f, 0f, 0f, 0f, 1f)

        assertEquals(90.0, headingDegrees(rotation), 0.01)
    }

    @Test
    fun `heading of an upright phone is where its back camera points`() {
        // Upright, camera west: device x points north, y up, z (screen normal) east.
        val rotation = floatArrayOf(0f, 0f, 1f, 1f, 0f, 0f, 0f, 1f, 0f)

        assertEquals(270.0, headingDegrees(rotation), 0.01)
    }

    @Test
    fun `photo list follows the rules and the game size`() {
        val standard = PhotoTarget.listFor(GameSize.Small, emptySet())
        val expert = PhotoTarget.listFor(GameSize.Small, setOf(CustomRule.ExpertPhotos, CustomRule.RandomPhoto))

        assertEquals(6, standard.size)
        assertEquals(9, expert.size)
        assertEquals(PhotoTarget.RandomLocation, expert.last())
        assertEquals(18, PhotoTarget.listFor(GameSize.Large, setOf(CustomRule.ExpertPhotos)).size)
    }
}
