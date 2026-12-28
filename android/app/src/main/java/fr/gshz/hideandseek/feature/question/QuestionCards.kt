package fr.gshz.hideandseek.feature.question

import androidx.compose.runtime.Composable
import androidx.compose.ui.res.stringResource
import fr.gshz.hideandseek.R
import fr.gshz.hideandseek.domain.model.AskedQuestion
import fr.gshz.hideandseek.domain.model.CustomRule
import fr.gshz.hideandseek.domain.model.QuestionCategory
import fr.gshz.hideandseek.domain.model.ThermometerResult
import fr.gshz.hideandseek.domain.model.cardEconomy

/** A "no" (or "colder") pays the hider double. An unanswerable question has no answer, so it is not a "no". */
internal fun AskedQuestion.earnsDoubleReward(customRules: Set<CustomRule>): Boolean =
    CustomRule.ExpertNoReward in customRules && when (category) {
        QuestionCategory.Radar -> radarAnswer == false
        QuestionCategory.Matching -> matchingAnswer == false
        QuestionCategory.Thermometer -> thermometerResult == ThermometerResult.Colder
        QuestionCategory.Measuring, QuestionCategory.Tentacles, QuestionCategory.Photos,
        QuestionCategory.Weather,
        -> false
    }

@Composable
internal fun questionCardsText(category: QuestionCategory, repeatCount: Int = 1, doubled: Boolean = false): String {
    val factor = if (doubled) 2 else 1
    val (draw, keep) = cardEconomy.getValue(category).let { (draw, keep) -> draw * factor to keep * factor }
    return when {
        repeatCount > 1 -> stringResource(R.string.chat_cards_line_repeat, draw, keep, repeatCount)
        draw == 1 -> stringResource(R.string.chat_cards_line_single)
        else -> stringResource(R.string.chat_cards_line, draw, keep)
    }
}
