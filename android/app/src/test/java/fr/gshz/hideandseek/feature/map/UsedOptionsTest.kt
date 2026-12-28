package fr.gshz.hideandseek.feature.map

import fr.gshz.hideandseek.domain.model.QuestionCategory
import fr.gshz.hideandseek.domain.model.UsedOption
import org.junit.jupiter.api.Assertions.assertFalse
import org.junit.jupiter.api.Assertions.assertTrue
import org.junit.jupiter.api.Test

class UsedOptionsTest {

    private val used = listOf(
        UsedOption(QuestionCategory.Radar, meters = 402.336),
        UsedOption(QuestionCategory.Matching, featureType = "transit_station", stationNameLength = true),
        UsedOption(QuestionCategory.Matching, featureType = "park"),
    )

    @Test
    fun `the selected chip is matched on its rounded distance and category`() {
        assertTrue(used.hasSelection(SimulationState(category = QuestionCategory.Radar, radiusMeters = 402)))
        assertFalse(used.hasSelection(SimulationState(category = QuestionCategory.Thermometer, distanceMeters = 402)))
    }

    @Test
    fun `matching options are told apart`() {
        val matching = SimulationState(category = QuestionCategory.Matching)
        assertTrue(used.hasSelection(matching.copy(featureType = "park")))
        assertFalse(used.hasSelection(matching.copy(transitLineSelected = true)))
        assertTrue(used.hasStationNameLength())
        assertFalse(used.hasFeature(QuestionCategory.Matching, "transit_station"))
    }
}
